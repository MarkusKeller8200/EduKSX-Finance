<?php

namespace App\Access;

use App\Models\User;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\RecoveryCodes;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Data\Actor;

/**
 * Zweiter Faktor (KONZEPT-ANMELDUNG §3): Einmalcodes aus einer Authenticator-App und acht Wiederherstellungscodes. Die
 * Bausteine kommen aus EduKSX-Core; gespeichert sind das Geheimnis verschlüsselt und die Codes als Hash.
 */
final class SecondFactor
{
    /** Neues, noch unbestätigtes Geheimnis anlegen (ein begonnener Schritt wird neu gestartet). */
    public static function begin(User $user): string
    {
        $secret = Totp::secret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'two_factor_recovery_codes' => null])->save();

        return $secret;
    }

    /**
     * Mit dem ersten Code bestätigen.
     *
     * @return list<string>|null Wiederherstellungscodes im Klartext (nur jetzt sichtbar) oder null bei falschem Code
     */
    public static function confirm(User $user, string $code): ?array
    {
        $secret = $user->two_factor_secret;
        $step = $secret === null ? null : Totp::verify($secret, $code);
        if ($step === null) {
            return null;
        }
        $codes = RecoveryCodes::generate();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step, 'two_factor_recovery_codes' => $codes['hashes']])->save();
        self::log('mfa.enabled', $user);

        return $codes['plain'];
    }

    /** Code aus der App oder ein Wiederherstellungscode; jeder Code gilt nur einmal. */
    public static function verify(User $user, string $code): bool
    {
        if (! $user->hasSecondFactor()) {
            return false;
        }
        $step = Totp::verify((string) $user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step !== null) {
            $user->forceFill(['two_factor_last_step' => $step])->saveQuietly();

            return true;
        }
        $left = RecoveryCodes::use($code, $user->two_factor_recovery_codes ?? []);
        if ($left === null) {
            return false;
        }
        $user->forceFill(['two_factor_recovery_codes' => $left])->save();
        self::log('mfa.recovery_used', $user, ['left' => count($left)]);

        return true;
    }

    /** Zurücksetzen durch die Administration, z. B. nach Verlust des Geräts. */
    public static function reset(User $user, ?User $by = null): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'two_factor_recovery_codes' => null])->save();
        self::log('mfa.reset', $user, ['target' => $user->id], $by);
    }

    /** @param  array<string, mixed>  $details */
    public static function log(string $event, User $user, array $details = [], ?User $by = null): void
    {
        LocalLogin::log($event, $user->organization_id, new Actor('user', ($by ?? $user)->id), $details);
    }
}
