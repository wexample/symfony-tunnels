<?php

namespace Wexample\SymfonyTunnels\Repository;

use Wexample\SymfonyHelpers\Repository\AbstractRepository;
use Wexample\SymfonyTunnels\Entity\Traits\Manipulator\TunnelSessionVariableEntityManipulatorTrait;
use Wexample\SymfonyTunnels\Entity\TunnelSession;
use Wexample\SymfonyTunnels\Entity\TunnelSessionVariable;
use Wexample\SymfonyTunnels\Enum\TunnelSessionStatus;

/**
 * @method TunnelSessionVariable|null find($id, $lockMode = null, $lockVersion = null)
 * @method TunnelSessionVariable|null findOneBy(array $criteria, array $orderBy = null)
 * @method TunnelSessionVariable      saveNewTunnelSessionVariable(TunnelSession $tunnelSession, string $name, mixed $value, ?string $cursorHash = null, bool $initial = false)
 * @method TunnelSessionVariable[]    findAll()
 * @method TunnelSessionVariable[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class TunnelSessionVariableRepository extends AbstractRepository
{
    use TunnelSessionVariableEntityManipulatorTrait;

    public function createNewTunnelSessionVariable(
        TunnelSession $tunnelSession,
        string $name,
        mixed $value,
        ?string $cursorHash = null,
        bool $initial = false,
    ): TunnelSessionVariable {
        $variable = new TunnelSessionVariable();

        $variable
            ->setName($name)
            ->setValue($value)
            ->setCursorHash($cursorHash)
            ->setInitial($initial)
            ->setDateCreatedNow();

        $variable->setTunnelSession($tunnelSession);
        $tunnelSession->addTunnelSessionVariable($variable);

        return $variable;
    }

    /**
     * A null cursor hash means the variable global to the session, which is a
     * scope of its own: it never matches a variable of the same name stored
     * under a cursor.
     */
    public function findOneByNameForCursor(
        TunnelSession $tunnelSession,
        string $name,
        ?string $cursorHash = null,
    ): ?TunnelSessionVariable {
        return $this->findOneBy([
            'tunnelSession' => $tunnelSession,
            'name' => $name,
            'cursorHash' => $cursorHash,
        ]);
    }

    /**
     * @return TunnelSessionVariable[]
     */
    public function findByCursorHash(
        TunnelSession $tunnelSession,
        string $cursorHash,
    ): array {
        return $this->findBy([
            'tunnelSession' => $tunnelSession,
            'cursorHash' => $cursorHash,
        ]);
    }

    /**
     * The variables of this name whose session has this status, each read
     * with its session: completed sessions keep their variables, and a name
     * alone would bring those of every one of them.
     *
     * @return TunnelSessionVariable[]
     */
    public function findByNameForSessionStatus(
        string $name,
        TunnelSessionStatus $status,
    ): array {
        return $this->createQueryBuilder('variable')
            ->addSelect('session')
            ->innerJoin('variable.tunnelSession', 'session')
            ->where('variable.name = :name')
            ->andWhere('session.status = :status')
            ->setParameter('name', $name)
            ->setParameter('status', $status)
            ->getQuery()
            ->getResult();
    }
}
