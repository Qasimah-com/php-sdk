<?php

declare(strict_types=1);

namespace Qasimha\Request;

final class Consumer
{
    private const NATIONAL_ID_PATTERN = '/^[12]\d{9}$/';

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|null
     */
    public static function normalize(array $input, Validator $validator, bool $emailRequired): ?array
    {
        $consumer = $validator->requiredObject($input, 'consumer', 'Consumer');
        if ($consumer === null) {
            return null;
        }
        $firstName = $validator->requiredString($consumer, 'firstName', 'Consumer.FirstName', 100);
        $lastName = $validator->requiredString($consumer, 'lastName', 'Consumer.LastName', 100);
        $phone = $validator->requiredString($consumer, 'phoneNumber', 'Consumer.PhoneNumber', 20);
        $email = $emailRequired
            ? $validator->requiredString($consumer, 'email', 'Consumer.Email', 255)
            : $validator->optionalString($consumer, 'email', 'Consumer.Email', 255);
        $nationalId = $validator->optionalString($consumer, 'nationalId', 'Consumer.NationalId', 10);
        if ($nationalId !== null && preg_match(self::NATIONAL_ID_PATTERN, $nationalId) !== 1) {
            $validator->error('Consumer.NationalId', 'must be 10 digits starting with 1 or 2');
            $nationalId = null;
        }

        $body = $consumer;
        $body['firstName'] = $firstName;
        $body['lastName'] = $lastName;
        $body['phoneNumber'] = $phone;
        $body['email'] = $email;
        $body['nationalId'] = $nationalId;

        return $body;
    }
}
