<?php

namespace Wexample\SymfonyTunnels\Repository;

use DateTime;
use DateTimeInterface;
use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyTunnels\Entity\Traits\Manipulator\TunnelSessionEntityManipulatorTrait;
use Wexample\SymfonyTunnels\Entity\TunnelSession;
use Wexample\SymfonyTunnels\Entity\TunnelSessionVariable;
use Wexample\SymfonyTunnels\Enum\TunnelSessionStatus;

/**
 * @method TunnelSession|null find($id, $lockMode = null, $lockVersion = null)
 * @method TunnelSession|null findOneBy(array $criteria, array $orderBy = null)
 * @method TunnelSession      saveNewTunnelSession(string $tunnel, ?string $ipV4 = null, ?string $userIdentifier = null, ?string $browserData = null)
 * @method TunnelSession[]    findAll()
 * @method TunnelSession[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class TunnelSessionRepository extends AbstractRepository
{
    use TunnelSessionEntityManipulatorTrait;

    public function createNewTunnelSession(
        string $tunnel,
        ?string $ipV4 = null,
        ?string $userIdentifier = null,
        ?string $browserData = null,
    ): TunnelSession {
        $session = new TunnelSession();

        // Cut to what the column holds: a longer User-Agent — an in-app
        // browser's — would have the database refuse the whole session.
        if ($browserData !== null) {
            $browserData = mb_substr($browserData, 0, TunnelSession::BROWSER_DATA_LENGTH);
        }

        $session
            ->setTunnel($tunnel)
            ->setIpV4($ipV4)
            ->setUserIdentifier($userIdentifier)
            ->setBrowserData($browserData)
            ->setDateCreatedNow();

        return $session;
    }

    /**
     * A resume hash alone is not enough to reopen a session: it must belong to
     * the tunnel being walked, and to the same visitor.
     */
    public function findOneByHashForTunnel(
        string $hash,
        string $tunnel,
        ?string $userIdentifier,
    ): ?TunnelSession {
        return $this->findOneBy([
            'hash' => $hash,
            'tunnel' => $tunnel,
            'userIdentifier' => $userIdentifier,
        ]);
    }

    /**
     * @param int|null $limit at most this many, all of them if null
     *
     * @return TunnelSession[] the opened sessions of this tunnel past their expiration date
     */
    public function findExpired(
        string $tunnel,
        DateTimeInterface $now = new DateTime(),
        ?int $limit = null,
    ): array {
        return $this->createQueryBuilder('session')
            ->where('session.tunnel = :tunnel')
            ->andWhere('session.status = :status')
            ->andWhere('session.dateExpiration < :now')
            ->setParameter('tunnel', $tunnel)
            ->setParameter('status', TunnelSessionStatus::OPENED)
            ->setParameter('now', $now)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Drops these sessions and their variables in two queries, whatever their
     * number, and lets go of them: removed one by one, each would have its
     * variables read first.
     *
     * @param TunnelSession[] $sessions
     */
    public function dropAll(array $sessions): void
    {
        $entityManager = $this->getEntityManager();

        $entityManager->wrapInTransaction(static function () use ($entityManager, $sessions): void {
            $entityManager->createQuery(sprintf('DELETE FROM %s variable WHERE variable.tunnelSession IN (:sessions)', TunnelSessionVariable::class))
                ->execute(['sessions' => $sessions]);
            $entityManager->createQuery(sprintf('DELETE FROM %s session WHERE session IN (:sessions)', TunnelSession::class))
                ->execute(['sessions' => $sessions]);
        });

        foreach ($sessions as $session) {
            $entityManager->detach($session);
        }
    }
}
