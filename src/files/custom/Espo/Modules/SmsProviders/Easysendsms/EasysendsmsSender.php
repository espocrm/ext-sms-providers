<?php
/************************************************************************
 * This file is part of SMS Providers extension for EspoCRM.
 *
 * Contributed by easysendsms (https://www.easysendsms.com).
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 ************************************************************************/

namespace Espo\Modules\SmsProviders\Easysendsms;

use Espo\Core\Exceptions\Error;
use Espo\Core\Sms\Sender;
use Espo\Core\Sms\Sms;
use Espo\Entities\Integration;
use Espo\ORM\EntityManager;
use RuntimeException;

class EasysendsmsSender implements Sender
{
    private $entityManager;

    public function __construct(EntityManager $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    public function send(Sms $sms): void
    {
        $integration = $this->entityManager->getEntity(Integration::ENTITY_TYPE, 'easysendsms');

        if (!$integration || !$integration->get('enabled')) {
            throw new Error('easysendsms integration is not enabled.');
        }

        $accepted = 0;

        try {
            $key = SmsRequest::apiKey($integration->get('easysendsmsApiKey'));

            // EspoCRM supplies a per-message or system from number when available.
            $from = $sms->getFromNumber() ?: $integration->get('easysendsmsSender');

            if ($from !== null && !is_string($from)) {
                throw new RuntimeException('Invalid sender ID.');
            }

            $sender = SmsRequest::sender($from);
            $recipients = SmsRequest::recipients($sms->getToNumberList());
            $text = $sms->getBody();
            $type = SmsRequest::encoding($text);

            $client = new ApiClient();

            // Validate every recipient before sending. Each request has one recipient so
            // partial success can be detected; stop after the first failure.
            foreach ($recipients as $recipient) {
                $client->send($key, $sender, $recipient, $text, $type);
                $accepted++;
            }
        } catch (RuntimeException $e) {
            // All messages raised by our helpers are safe; never include payload or credentials.
            throw new Error('easysendsms: ' . $e->getMessage() . ' Accepted recipients before failure: ' . $accepted . '.');
        }
    }
}
