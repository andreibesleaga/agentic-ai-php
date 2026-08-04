<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * Where refunds wait for a person. The domain names the operations; the
 * Eloquent implementation in `app/Infrastructure` knows about tables.
 */
interface ApprovalRepository
{
    /**
     * Persist an approval and return it with its assigned id.
     */
    public function save(Approval $approval): Approval;

    public function find(int $id): ?Approval;

    /**
     * Every undecided approval, oldest first.
     *
     * @return list<Approval>
     */
    public function pending(): array;
}
