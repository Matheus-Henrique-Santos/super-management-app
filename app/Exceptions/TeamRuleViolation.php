<?php

namespace App\Exceptions;

use DomainException;

/**
 * A team change that would break a business rule. The message is shown to the user.
 */
final class TeamRuleViolation extends DomainException
{
    public static function lastOwner(): self
    {
        return new self('A empresa precisa de pelo menos um proprietário. Promova outra pessoa antes.');
    }

    public static function invitationUnavailable(): self
    {
        return new self('Este convite expirou ou já foi usado. Peça um novo convite ao proprietário da empresa.');
    }

    public static function emailTaken(): self
    {
        return new self('Já existe uma conta com este e-mail.');
    }
}
