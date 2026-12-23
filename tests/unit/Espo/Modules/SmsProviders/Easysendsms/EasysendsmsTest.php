<?php
/************************************************************************
 * This file is part of SMS Providers extension for EspoCRM.
 * Contributed by easysendsms (https://www.easysendsms.com).
 * SPDX-License-Identifier: GPL-3.0-or-later
 ************************************************************************/

namespace Espo\Modules\SmsProviders\Easysendsms;

use PHPUnit\Framework\TestCase;
use RuntimeException;

class EasysendsmsTest extends TestCase
{
    public function testRecipientsAndSender(): void
    {
        self::assertSame(['15555550123', '447700900123'], SmsRequest::recipients([
            '+1 (555) 555-0123',
            '0015555550123',
            '+44 7700 900123',
        ]));
        self::assertSame('Alert', SmsRequest::sender('Alert'));
        self::assertSame('+15555550123', SmsRequest::sender('+15555550123'));
        self::assertSame('012345678901234', SmsRequest::sender('012345678901234'));
    }

    public function testInvalidRecipientRejectsEntireList(): void
    {
        $this->expectException(RuntimeException::class);
        SmsRequest::recipients(['15555550123', 'abc1234']);
    }

    public function testInvalidSender(): void
    {
        $this->expectException(RuntimeException::class);
        SmsRequest::sender('LongSenderID');
    }

    public function testEncodingAndLimits(): void
    {
        self::assertSame('0', SmsRequest::encoding('Hello € ^'));
        self::assertSame('0', SmsRequest::encoding(str_repeat('a', 765)));
        self::assertSame('0', SmsRequest::encoding(str_repeat('^', 380)));
        self::assertSame('1', SmsRequest::encoding('مرحبا'));
        self::assertSame('1', SmsRequest::encoding(str_repeat('界', 335)));
        self::assertSame('1', SmsRequest::encoding(str_repeat('😀', 165)));
    }

    public function testGsmLimit(): void
    {
        $this->expectException(RuntimeException::class);
        SmsRequest::encoding(str_repeat('a', 766));
    }

    public function testGsmExtensionBoundary(): void
    {
        $this->expectException(RuntimeException::class);
        SmsRequest::encoding(str_repeat('^', 381));
    }

    public function testUnicodeLimit(): void
    {
        $this->expectException(RuntimeException::class);
        SmsRequest::encoding(str_repeat('界', 336));
    }

    public function testUnicodeSurrogateBoundary(): void
    {
        $this->expectException(RuntimeException::class);
        SmsRequest::encoding(str_repeat('😀', 166));
    }

    public function testInvalidUtf8(): void
    {
        $this->expectException(RuntimeException::class);
        SmsRequest::encoding("\xff");
    }

    public function testEmptyMessage(): void
    {
        $this->expectException(RuntimeException::class);
        SmsRequest::encoding('');
    }

    public function testHeaderInjectionRejected(): void
    {
        $this->expectException(RuntimeException::class);
        SmsRequest::apiKey("key\r\nInjected: header");
    }

    public function testRequestAndResponse(): void
    {
        $client = new class extends ApiClient {
            public $key;
            public $payload;
            public $calls = 0;

            protected function post(string $apiKey, string $payload): array
            {
                $this->calls++;
                $this->key = $apiKey;
                $this->payload = json_decode($payload, true);

                return [200, '{"status":"OK","messageIds":["OK: 69991a73-a560-429f-9c5a-3251dc1522bb"]}'];
            }
        };

        $client->send('EXAMPLE_KEY', 'Alert', '15555550123', 'Hello', '0');

        self::assertSame(1, $client->calls);
        self::assertSame('EXAMPLE_KEY', $client->key);
        self::assertSame([
            'from' => 'Alert',
            'to' => '15555550123',
            'text' => 'Hello',
            'type' => '0',
        ], $client->payload);
    }

    public function testApiErrorWithHttp200(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API error 4012');
        ApiClient::assertAccepted(200, '{"error":4012,"description":"Invalid number."}');
    }

    public function testRecipientErrorWithOkStatus(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API error 4012');
        ApiClient::assertAccepted(200, '{"status":"OK","messageIds":["ERR: 4012"]}');
    }

    public function testMalformedResponseFailsClosed(): void
    {
        $this->expectException(RuntimeException::class);
        ApiClient::assertAccepted(200, '<html>error</html>');
    }

    public function testMissingMessageIdFailsClosed(): void
    {
        $this->expectException(RuntimeException::class);
        ApiClient::assertAccepted(200, '{"status":"OK","messageIds":[]}');
    }

    public function testRateLimitFailsClosed(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP status 429');
        ApiClient::assertAccepted(429, '{}');
    }

    public function testAmbiguousFailureNotRetried(): void
    {
        $client = new class extends ApiClient {
            public $calls = 0;

            protected function post(string $apiKey, string $payload): array
            {
                $this->calls++;

                throw new RuntimeException('Simulated transport timeout.');
            }
        };

        try {
            $client->send('EXAMPLE_KEY', 'Alert', '15555550123', 'Hello', '0');
            self::fail('Expected exception.');
        } catch (RuntimeException $e) {
            self::assertSame(1, $client->calls);
        }
    }

    public function testProviderErrorDoesNotIncludeResponseBody(): void
    {
        try {
            ApiClient::assertAccepted(401, '{"error":4003,"description":"EXAMPLE_SECRET"}');
            self::fail('Expected exception.');
        } catch (RuntimeException $e) {
            self::assertStringNotContainsString('EXAMPLE_SECRET', $e->getMessage());
        }
    }
}
