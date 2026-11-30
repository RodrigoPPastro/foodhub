<?php

/**
 * TOTP (RFC 6238) — código de 6 dígitos do app autenticador (Google/Microsoft Authenticator, Authy...).
 * Implementado sem biblioteca externa: HMAC-SHA1, passo de 30 s, tolerância de ±1 passo.
 */
class TotpService
{
    private const ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PASSO = 30;

    public static function gerarSegredo(): string
    {
        $s = '';
        for ($i = 0; $i < 32; $i++) {          // 32 letras base32 = 160 bits
            $s .= self::ALFABETO[random_int(0, 31)];
        }
        return $s;
    }

    public static function codigo(string $segredoBase32, ?int $momento = null, int $deslocamento = 0): string
    {
        $contador = intdiv($momento ?? time(), self::PASSO) + $deslocamento;
        $hmac = hash_hmac('sha1', pack('N*', 0, $contador), self::decodificar($segredoBase32), true);
        $o = ord($hmac[19]) & 0x0F;
        $bin = ((ord($hmac[$o]) & 0x7F) << 24) | (ord($hmac[$o + 1]) << 16) | (ord($hmac[$o + 2]) << 8) | ord($hmac[$o + 3]);
        return str_pad((string) ($bin % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Confere o código. Devolve o "passo" aceito (para impedir reuso do mesmo código) ou null.
     * @param int $ultimoPasso último passo já aceito — códigos desse passo ou anteriores são recusados.
     */
    public static function verificar(string $segredoBase32, string $codigo, int $ultimoPasso = 0, ?int $momento = null): ?int
    {
        $codigo = preg_replace('/\s+/', '', $codigo);
        if (!preg_match('/^\d{6}$/', $codigo)) {
            return null;
        }
        $base = intdiv($momento ?? time(), self::PASSO);
        for ($d = -1; $d <= 1; $d++) {
            $passo = $base + $d;
            if ($passo > $ultimoPasso && hash_equals(self::codigo($segredoBase32, $passo * self::PASSO), $codigo)) {
                return $passo;
            }
        }
        return null;
    }

    public static function uri(string $segredo, string $conta, string $emissor = 'FOOD HUB Central'): string
    {
        return 'otpauth://totp/' . rawurlencode($emissor . ':' . $conta) . '?secret=' . $segredo
            . '&issuer=' . rawurlencode($emissor) . '&algorithm=SHA1&digits=6&period=30';
    }

    private static function decodificar(string $b32): string
    {
        $b32 = strtoupper(preg_replace('/[\s=]/', '', $b32));
        $bits = '';
        foreach (str_split($b32) as $c) {
            $p = strpos(self::ALFABETO, $c);
            if ($p === false) {
                throw new InvalidArgumentException('Segredo TOTP inválido.');
            }
            $bits .= str_pad(decbin($p), 5, '0', STR_PAD_LEFT);
        }
        $bin = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $bin .= chr(bindec($byte));
            }
        }
        return $bin;
    }
}
