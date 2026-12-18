<?php

namespace App\Journal;

use App\Entity\User;
use Doctrine\DBAL\Connection;

/**
 * Trace dans kp_journal le retour d'un utilisateur dont la session est encore valide (refresh cookie),
 * qui ne repasse donc pas par /auth/login. Une seule ligne par fenêtre d'inactivité : tant que l'utilisateur
 * a une connexion ou une reprise récente, les renouvellements automatiques n'écrivent rien.
 */
final class SessionResumeLogger
{
    public const ACTION = 'Reprise de session';

    /** Fenêtre pendant laquelle une connexion ou une reprise déjà journalisée évite d'en écrire une autre. */
    public const WINDOW_HOURS = 12;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function logIfDue(User $user): void
    {
        try {
            if ($this->hasRecentEntry($user->getUserIdentifier())) {
                return;
            }

            $identity = trim($user->getPrenom() . ' ' . $user->getNom());
            $this->connection->executeStatement(
                'INSERT INTO kp_journal (Dates, Users, Actions, Journal) VALUES (NOW(), ?, ?, ?)',
                [$user->getUserIdentifier(), self::ACTION, $identity ?: $user->getUserIdentifier()],
            );
        } catch (\Exception) {
            // Le journal ne doit jamais bloquer le renouvellement de la session.
        }
    }

    private function hasRecentEntry(string $userCode): bool
    {
        return false !== $this->connection->fetchOne(
            "SELECT 1 FROM kp_journal
             WHERE Users = ? AND (Actions LIKE 'Connexion%' OR Actions = ?)
               AND Dates > NOW() - INTERVAL " . self::WINDOW_HOURS . ' HOUR
             LIMIT 1',
            [$userCode, self::ACTION],
        );
    }
}
