<?php

namespace App\Enums;

enum LaravelRuntime: string
{
    case Php = 'php';
    case Rust = 'rust';
    case Go = 'go';
    case Unsure = 'unsure';

    public function label(): string
    {
        return match ($this) {
            self::Php => 'PHP',
            self::Rust => 'Rust',
            self::Go => 'Go',
            self::Unsure => 'Unsure',
        };
    }
}
