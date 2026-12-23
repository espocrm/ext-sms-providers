<?php
/************************************************************************
 * This file is part of SMS Providers extension for EspoCRM.
 *
 * Contributed by easysendsms (https://www.easysendsms.com).
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 ************************************************************************/

namespace Espo\Modules\SmsProviders\Easysendsms;

use RuntimeException;

class ApiClient
{
    private const ENDPOINT = 'https://restapi.easysendsms.app/v1/rest/sms/send';
    private const CONNECT_TIMEOUT = 5;
    private const REQUEST_TIMEOUT = 20;
    private const MAX_RESPONSE_BYTES = 65536;

    public function send(string $apiKey, string $sender, string $recipient, string $text, string $type): void
    {
        $apiKey = SmsRequest::apiKey($apiKey);

        $payload = json_encode([
            'from' => $sender,
            'to' => $recipient,
            'text' => $text,
            'type' => $type,
        ]);

        if ($payload === false) {
            throw new RuntimeException('Could not encode the SMS request.');
        }

        list($status, $body) = $this->post($apiKey, $payload);
        self::assertAccepted($status, $body);
    }

    protected function post(string $apiKey, string $payload): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is required.');
        }

        $ch = curl_init(self::ENDPOINT);

        if ($ch === false) {
            throw new RuntimeException('Could not initialize the SMS request.');
        }

        $body = '';

        try {
            $configured = curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => [
                    'apikey: ' . $apiKey,
                    'Content-Type: application/json',
                    'Accept: application/json',
                ],
                CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
                CURLOPT_TIMEOUT => self::REQUEST_TIMEOUT,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_MAXREDIRS => 0,
                CURLOPT_HEADER => false,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > self::MAX_RESPONSE_BYTES) {
                        return 0;
                    }

                    $body .= $chunk;

                    return strlen($chunk);
                },
            ]);

            if (!$configured) {
                throw new RuntimeException('Could not configure the SMS request.');
            }

            $result = curl_exec($ch);

            if ($result === false) {
                // Transport failures may occur after the gateway accepted the message.
                throw new RuntimeException('SMS acceptance is unknown after a transport error; check reports before retrying.');
            }

            return [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), $body];
        } finally {
            curl_close($ch);
        }
    }

    public static function assertAccepted(int $status, string $body): void
    {
        $data = json_decode($body, true);

        if (is_array($data) && array_key_exists('error', $data)) {
            $code = $data['error'];

            if (is_int($code) && ($code >= 4001 && $code <= 4017 || in_array($code, [405, 415], true))) {
                throw new RuntimeException('API error ' . $code . '; check reports before retrying.');
            }

            throw new RuntimeException('API returned an unrecognized error; check reports before retrying.');
        }

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('HTTP status ' . $status . '; check reports before retrying.');
        }

        if (!is_array($data) || ($data['status'] ?? null) !== 'OK' ||
            !isset($data['messageIds']) || !is_array($data['messageIds']) || count($data['messageIds']) !== 1 ||
            !isset($data['messageIds'][0]) || !is_string($data['messageIds'][0])) {
            throw new RuntimeException('SMS acceptance is unknown; check reports before retrying.');
        }

        $messageId = $data['messageIds'][0];

        if (preg_match('/\AERR: (40[0-9]{2})\z/D', $messageId, $matches)) {
            throw new RuntimeException('API error ' . $matches[1] . '; check reports before retrying.');
        }

        if (!preg_match('/\AOK: [A-Za-z0-9-]{1,128}\z/D', $messageId)) {
            throw new RuntimeException('SMS acceptance is unknown; check reports before retrying.');
        }
    }
}
