<?php

declare(strict_types=1);

namespace UniversalMime\Email;

use UniversalMime\Attributes\RFC;

/**
 * Priorité d'un email : X-Priority (1 à 5), que lisent les clients de messagerie, et
 * Importance, le header de la RFC 2156 (§5.3), qui n'a que trois niveaux.
 */
#[RFC([['2156', 'MIXER (section 5.3, Importance)']])]
enum Priority: int
{
    case Highest = 1;
    case High = 2;
    case Normal = 3;
    case Low = 4;
    case Lowest = 5;

    public function importance(): string
    {
        return match ($this) {
            self::Highest, self::High => 'high',
            self::Normal => 'normal',
            self::Low, self::Lowest => 'low',
        };
    }

    /** Forme usuelle : "1 (Highest)". */
    public function xPriority(): string
    {
        return "{$this->value} ({$this->name})";
    }
}
