<?php

namespace App\Support;

/** Dari and Pashto names are typed in many ways (ي or ی, ك or ک, with or without a space): one key for all of them. */
class Names
{
    public static function key(?string $name): string
    {
        $name = mb_strtolower(trim((string) $name));
        $name = strtr($name, ['ي' => 'ی', 'ى' => 'ی', 'ې' => 'ی', 'ۍ' => 'ی', 'ئ' => 'ی', 'ك' => 'ک', 'ګ' => 'گ', 'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ۀ' => 'ه', 'ؤ' => 'و']);

        // harakat, tatweel, zero-width joiners, spaces and signs
        return mb_substr(preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{0640}\x{200B}-\x{200F}\s\p{P}\p{S}]+/u', '', $name) ?? '', 0, 150);
    }
}
