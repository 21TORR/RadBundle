<?php declare(strict_types=1);

namespace Torr\Rad\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Torr\Rad\Exception\Doctrine\InvalidDoctrineChangeCheckException;

/**
 * @deprecated this class is deprecated and will be removed in v4
 */
final readonly class DoctrineChangeChecker
{
	// TODO remove in v4
	/**
	 */
	public function __construct (
		private ManagerRegistry $managerRegistry,
	)
	{
		/** @phpstan-ignore-next-line todoBy.sfDeprecation */
		trigger_deprecation(
			"21torr/rad",
			"3.4.6",
			"Using %s is deprecated and will be removed in v4.",
			self::class,
		);
	}

	/**
	 * Determines whether any content globally in any of the entities (or the entities themselves)
	 * has changed. Only changing "timeModified" doesn't count as content change.
	 *
	 * @api
	 */
	public function hasContentChanged () : bool
	{
		$defaultEntityManager = $this->managerRegistry->getManager();

		if (!$defaultEntityManager instanceof EntityManagerInterface)
		{
			throw new InvalidDoctrineChangeCheckException(\sprintf(
				"Default manager is no entity manager, but '%s'",
				get_debug_type($defaultEntityManager),
			));
		}

		// clone the uow, to not touch the original calculated changesets
		$unitOfWork = clone $defaultEntityManager->getUnitOfWork();
		$unitOfWork->computeChangeSets();

		// If any entity was added / removed, something changed, so early exit
		if (
			\count($unitOfWork->getScheduledEntityInsertions()) > 0
			|| \count($unitOfWork->getScheduledEntityDeletions()) > 0
			|| \count($unitOfWork->getScheduledCollectionUpdates()) > 0
			|| \count($unitOfWork->getScheduledCollectionDeletions()) > 0
		)
		{
			return true;
		}

		foreach ($unitOfWork->getScheduledEntityUpdates() as $entity)
		{
			$changes = $unitOfWork->getEntityChangeSet($entity);

			// if only timeModified changed, then nothing in the content changed
			if (1 === \count($changes) && "timeModified" === array_key_first($changes))
			{
				continue;
			}

			return true;
		}

		return false;
	}

	/**
	 * Returns the changes of the given entity
	 *
	 * @param string[] $redactFields If present, these fields values will be overwritten with "(redacted)"
	 *
	 * @return array<string, array{"old": mixed, "new": mixed}>
	 */
	public function getEntityChanges (
		object $entity,
		array $redactFields = [],
	) : array
	{
		$entityClass = $entity::class;
		$entityManager = $this->managerRegistry->getManagerForClass($entityClass);

		if (!$entityManager instanceof EntityManagerInterface)
		{
			throw new InvalidDoctrineChangeCheckException(\sprintf(
				"Could not fetch entity manager for entity of type '%s'",
				$entityClass,
			));
		}

		// clone the uow, to not touch the original calculated changesets
		$unitOfWork = clone $entityManager->getUnitOfWork();
		$unitOfWork->computeChangeSets();

		$changes = $unitOfWork->getEntityChangeSet($entity);
		$transformed = [];

		foreach ($changes as $key => $values)
		{
			if (\in_array($key, $redactFields, true))
			{
				$values = ["(redacted)", "(redacted)"];
			}

			$transformed[$key] = [
				"old" => $values[0],
				"new" => $values[1],
			];
		}

		return $transformed;
	}
}
