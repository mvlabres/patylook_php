<?php

declare(strict_types=1);

namespace Patylook\Support;

/**
 * The PIX "copia e cola" text (BR Code, EMV QRCPS-MPM) of a static code that pays a key. The customer picks the
 * amount in the bank app, so no amount is set. It is the text that goes inside the QR Code.
 */
final class Pix
{
    /** Merchant city is mandatory in the code, and the banks do not check it. */
    private const CITY = 'BRASIL';

    private function __construct()
    {
    }

    /**
     * @param string $key the PIX key as registered (CPF/CNPJ digits, phone with +55, e-mail or random key)
     * @param string $merchantName who receives the payment (shown by the bank app); accents are dropped
     * @return ?string null when the key is empty or too long to fit (77 characters)
     */
    public static function payload(string $key, string $merchantName): ?string
    {
        $key = trim($key);
        if ($key === '' || strlen($key) > 77) {
            return null;
        }
        $account = self::field('00', 'BR.GOV.BCB.PIX') . self::field('01', $key);
        $payload = self::field('00', '01')
            . self::field('01', '11') // static: the same code can be paid many times
            . self::field('26', $account)
            . self::field('52', '0000')
            . self::field('53', '986') // BRL
            . self::field('58', 'BR')
            . self::field('59', self::clean($merchantName, 25, 'LOJA'))
            . self::field('60', self::CITY)
            . self::field('62', self::field('05', '***'))
            . '6304';
        return $payload . self::crc16($payload);
    }

    private static function field(string $id, string $value): string
    {
        return $id . sprintf('%02d', strlen($value)) . $value;
    }

    /** Upper case ASCII letters, digits and spaces only, as the format wants. */
    private static function clean(string $text, int $max, string $fallback): string
    {
        $plain = strtr($text, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
            'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ç' => 'C', 'Ñ' => 'N',
        ]);
        $plain = trim((string) preg_replace('/[^A-Z0-9 ]+/', '', strtoupper($plain)));
        $plain = trim(substr($plain, 0, $max));
        return $plain === '' ? $fallback : $plain;
    }

    /** CRC-16/CCITT-FALSE (polynomial 0x1021, start 0xFFFF) in upper case hex. */
    public static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        foreach (str_split($data) as $char) {
            $crc ^= ord($char) << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000) !== 0 ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
            }
        }
        return sprintf('%04X', $crc);
    }
}
