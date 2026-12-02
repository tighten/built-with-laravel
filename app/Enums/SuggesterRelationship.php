<?php

namespace App\Enums;

enum SuggesterRelationship: string
{
    case Founder = 'founder';
    case Employee = 'employee';
    case Contractor = 'contractor';
    case User = 'user';
    case Observer = 'observer';

    public function label(): string
    {
        return match ($this) {
            self::Founder => 'I founded or own it',
            self::Employee => 'I work there',
            self::Contractor => 'I built it for them (agency/contractor)',
            self::User => "I'm a customer or user",
            self::Observer => 'No direct connection',
        };
    }
}
