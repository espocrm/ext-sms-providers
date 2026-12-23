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

class SmsRequest
{
    // GSM 03.38 default and extension alphabets. Extension characters consume two septets.
    private const GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
    private const GSM_EXTENSION = "\f^{}\\[~]|€";

    public static function recipients(array $numbers): array
    {
        if (!$numbers) {
            throw new RuntimeException('No recipient phone number.');
        }

        $result = [];

        foreach ($numbers as $number) {
            if (!is_string($number)) {
                throw new RuntimeException('Invalid recipient phone number.');
            }

            $number = preg_replace('/[ \t().-]/', '', trim($number));

            if (substr($number, 0, 2) === '00') {
                $number = substr($number, 2);
            } elseif (substr($number, 0, 1) === '+') {
                $number = substr($number, 1);
            }

            if (!preg_match('/\A[1-9][0-9]{5,14}\z/D', $number)) {
                throw new RuntimeException('Invalid international recipient phone number.');
            }

            $result[] = $number;
        }

        return array_values(array_unique($result, SORT_STRING));
    }

    public static function sender(?string $value): string
    {
        $value = trim($value ?? '');

        if (preg_match('/\A\+?[0-9]{1,15}\z/D', $value)) {
            return $value;
        }

        if (preg_match('/\A(?=.*[A-Za-z])[A-Za-z0-9 ]{1,11}\z/D', $value)) {
            return $value;
        }

        throw new RuntimeException('An authorized numeric or alphanumeric sender ID is required.');
    }

    public static function encoding(string $text): string
    {
        if ($text === '' || !preg_match('//u', $text)) {
            throw new RuntimeException('The message must contain valid UTF-8 text.');
        }

        $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $costs = [];

        foreach ($characters as $character) {
            if (strpos(self::GSM_BASIC, $character) !== false) {
                $costs[] = 1;
            } elseif (strpos(self::GSM_EXTENSION, $character) !== false) {
                $costs[] = 2;
            } else {
                // Unicode uses UTF-16 code units; supplementary characters consume two.
                $costs = array_map(function (string $item): int {
                    return strlen($item) === 4 ? 2 : 1;
                }, $characters);

                self::checkParts($costs, 70, 67);

                return '1';
            }
        }

        self::checkParts($costs, 160, 153);

        return '0';
    }

    private static function checkParts(array $costs, int $singleLimit, int $partLimit): void
    {
        if (array_sum($costs) <= $singleLimit) {
            return;
        }

        $parts = 1;
        $used = 0;

        foreach ($costs as $cost) {
            if ($used + $cost > $partLimit) {
                $parts++;
                $used = 0;
            }

            $used += $cost;
        }

        if ($parts > 5) {
            throw new RuntimeException('The message exceeds the five-part SMS limit.');
        }
    }

    public static function apiKey($apiKey): string
    {
        if (!is_string($apiKey) || $apiKey === '' || preg_match('/[\x00-\x20\x7f]/', $apiKey)) {
            throw new RuntimeException('A valid REST API key is required.');
        }

        return $apiKey;
    }
}
