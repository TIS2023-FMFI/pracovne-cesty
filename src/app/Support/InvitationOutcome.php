<?php

namespace App\Support;

/**
 * Collects what happened to each address in one batch of invitations and words it for the secretariat
 * (Collecting Parameter: the controller hands it each address's outcome, it builds the flash messages).
 * Successful invitations go to the short-lived 'message'; everything the secretariat must read goes to 'warning',
 * which stays on screen until confirmed.
 */
final class InvitationOutcome
{
    private const SEPARATOR = ', ';

    private array $invited = [];

    private array $renewed = [];

    private array $withActiveAccount = [];

    private array $withDeactivatedAccount = [];

    private array $malformed = [];

    public function invited(string $email): void
    {
        $this->invited[] = $email;
    }

    public function renewed(string $email): void
    {
        $this->renewed[] = $email;
    }

    public function hasActiveAccount(string $email): void
    {
        $this->withActiveAccount[] = $email;
    }

    public function hasDeactivatedAccount(string $email): void
    {
        $this->withDeactivatedAccount[] = $email;
    }

    public function malformed(string $email): void
    {
        $this->malformed[] = $email;
    }

    /**
     * @return array<string, string> session flash data
     */
    public function flash(): array
    {
        $flash = [];
        if ($this->invited !== []) {
            $flash['message'] = 'Pozvánky boli odoslané na tieto adresy: ' . $this->listed($this->invited);
        }

        $warnings = $this->warnings();
        if ($warnings !== []) {
            $flash['warning'] = implode("\n", $warnings);
        }

        return $flash;
    }

    private function warnings(): array
    {
        $warnings = [];
        if ($this->renewed !== []) {
            $warnings[] = 'Na tieto adresy už pozvánka bola poslaná skôr. Poslali sme novú, starý odkaz už neplatí: '
                . $this->listed($this->renewed);
        }
        if ($this->withActiveAccount !== []) {
            $warnings[] = 'Pozvánka sa neposlala, tieto adresy už majú účet: ' . $this->listed($this->withActiveAccount);
        }
        if ($this->withDeactivatedAccount !== []) {
            $warnings[] = 'Pozvánka sa neposlala, tieto adresy majú deaktivovaný účet. '
                . 'Aktivujte ho v zozname používateľov (tlačidlo „Neaktívni používatelia“): '
                . $this->listed($this->withDeactivatedAccount);
        }
        if ($this->malformed !== []) {
            $warnings[] = 'Pozvánka sa neposlala, adresa nemá správny formát: ' . $this->listed($this->malformed);
        }

        return $warnings;
    }

    private function listed(array $emails): string
    {
        return implode(self::SEPARATOR, $emails);
    }
}
