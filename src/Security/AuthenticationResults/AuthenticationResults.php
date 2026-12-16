<?php

declare(strict_types=1);

namespace UniversalMime\Security\AuthenticationResults;

use UniversalMime\Attributes\RFC;
use UniversalMime\Exception\WriteException;
use UniversalMime\Model\Header;
use UniversalMime\Security\Dkim\DkimResult;

/**
 * Le header Authentication-Results qu'ajoute un serveur de réception après ses vérifications,
 * pour les agents en aval. Un serveur doit retirer ceux que des tiers ont pu glisser avec son
 * authserv-id (§5) : ce header ne prouve rien par lui-même.
 */
#[RFC([['8601', 'Message Header Field for Indicating Message Authentication Status']])]
final class AuthenticationResults
{
    /** RFC 2045 §5.1 : token. */
    private const TOKEN = '/^[A-Za-z0-9!#$%&\'*+.^_`{|}~-]+$/D';
    /** §2.2 : une identité s'écrit "[local-part]@domaine", sans guillemets. */
    private const IDENTITY = '/^[A-Za-z0-9!#$%&\'*+\/=?^_`{|}~.-]*@[A-Za-z0-9.-]+$/D';
    /** §2.2 : Keyword de SMTP (RFC 5321 §4.1.2), et "ptype.property". */
    private const KEYWORD = '/^[A-Za-z0-9][A-Za-z0-9-]*(?:\/[0-9]+)?$/D';
    private const PROPERTY = '/^[A-Za-z0-9][A-Za-z0-9-]*\.[A-Za-z0-9][A-Za-z0-9_-]*$/D';

    /**
     * @param string $authservId nom du service qui a vérifié, en général son nom d'hôte (§2.5)
     * @param list<AuthenticationResult> $results aucun : aucune vérification faite ("none")
     */
    public function __construct(
        public readonly string $authservId,
        public readonly array $results,
    ) {
    }

    /**
     * Les résultats de DkimVerifier::verify() ; sans signature, "dkim=none" (§2.7.1).
     */
    public static function ofDkim(string $authservId, DkimResult ...$results): self
    {
        $dkim = array_map(static fn (DkimResult $result): AuthenticationResult => new AuthenticationResult(
            'dkim',
            $result->status->value,
            $result->reason,
            ['header.d' => $result->domain, 'header.s' => $result->selector],
        ), array_values($results));

        return new self($authservId, $dkim === [] ? [new AuthenticationResult('dkim', 'none')] : $dkim);
    }

    /**
     * @throws WriteException méthode, résultat ou propriété hors de la grammaire du §2.2
     */
    public function toHeader(): Header
    {
        $value = self::value($this->authservId);
        foreach ($this->results as $result) {
            if (!preg_match(self::KEYWORD, $result->method) || !preg_match(self::KEYWORD, $result->result)) {
                throw new WriteException("Méthode ou résultat invalide : {$result->method}={$result->result}.");
            }
            $value .= "; {$result->method}={$result->result}";
            if ($result->reason !== '') {
                $value .= ' reason=' . self::value($result->reason);
            }
            foreach ($result->properties as $property => $propertyValue) {
                if (!preg_match(self::PROPERTY, $property)) {
                    throw new WriteException("Propriété invalide : {$property}.");
                }
                $value .= " {$property}=" . (preg_match(self::IDENTITY, $propertyValue) ? $propertyValue : self::value($propertyValue));
            }
        }

        return new Header('Authentication-Results', $this->results === [] ? "{$value}; none" : $value);
    }

    /** RFC 2045 §5.1 : token, sinon quoted-string. */
    private static function value(string $value): string
    {
        return preg_match(self::TOKEN, $value)
            ? $value
            : '"' . addcslashes($value, '"\\') . '"';
    }
}
