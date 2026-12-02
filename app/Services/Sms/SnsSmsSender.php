<?php

namespace App\Services\Sms;

use App\Contracts\SmsSender;
use App\Support\PhoneNumber;
use Aws\Exception\AwsException;
use Aws\Sns\SnsClient;
use RuntimeException;

/**
 * SMS-küldés AWS SNS-en keresztül, "Transactional" típusként (magasabb
 * kézbesítési prioritás, mint a "Promotional").
 */
class SnsSmsSender implements SmsSender
{
    public function __construct(
        private SnsClient $client,
        private ?string $senderId = null,
    ) {}

    public function send(string $phoneNumber, string $message): void
    {
        $attributes = [
            'AWS.SNS.SMS.SMSType' => ['DataType' => 'String', 'StringValue' => 'Transactional'],
        ];

        if (filled($this->senderId)) {
            $attributes['AWS.SNS.SMS.SenderID'] = ['DataType' => 'String', 'StringValue' => $this->senderId];
        }

        try {
            $this->client->publish([
                'PhoneNumber' => $phoneNumber,
                'Message' => $message,
                'MessageAttributes' => $attributes,
            ]);
        } catch (AwsException $e) {
            // Az AWS hibaüzenete tartalmazhatja a telefonszámot (és az SMS
            // szövegét, benne a kóddal) - a logba/hibajelentőbe csak a
            // maszkolt szám és a hibakód kerülhet.
            throw new RuntimeException(sprintf(
                'SNS SMS-küldés sikertelen (%s, %s)',
                PhoneNumber::mask($phoneNumber),
                $e->getAwsErrorCode() ?? 'ismeretlen hibakód',
            ));
        }
    }
}
