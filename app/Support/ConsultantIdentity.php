<?php

namespace App\Support;

/** Danışman talebi eşleştirmesi için telefon ve ad-soyad tek biçime çevrilir. */
final class ConsultantIdentity
{
    /** 0530..., +90530..., 90530..., 530... => 5301234567 */
    public static function phone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '0090')) {
            $digits = substr($digits, 4);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '90')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return $digits;
    }

    public static function isValidMobile(string $normalized): bool
    {
        return (bool) preg_match('/^5\d{9}$/', $normalized);
    }

    /** Büyük/küçük harf, Türkçe karakter ve fazla boşluk farkı yok sayılır: "ŞAHİN  Çelik" == "sahin celik". */
    public static function name(?string $name): string
    {
        $name = strtr(trim((string) $name), ['İ' => 'i', 'I' => 'ı']);
        $name = mb_strtolower($name, 'UTF-8');
        $name = strtr($name, ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'i̇' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u']);

        return preg_replace('/\s+/u', ' ', $name) ?? $name;
    }
}
