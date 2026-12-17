<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

namespace GlpiPlugin\Scheduledsend;

use Change;
use ChangeTask;
use ChangeValidation;
use CommonITILObject;
use ITILFollowup;
use ITILSolution;
use RuntimeException;
use Ticket;
use TicketTask;
use TicketValidation;

/** A closed set of native ITIL parents. Ticket rows retain their historical FK. */
final readonly class ItemRef
{
    private function __construct(public string $type, public int $id)
    {
    }

    public static function of(string $type, int $id): self
    {
        if (!in_array($type, [Ticket::class, Change::class], true) || $id < 1 || $id > 4294967295) {
            throw new RuntimeException('Invalid ITIL parent.');
        }
        return new self($type, $id);
    }

    public static function fromRow(array $row): self
    {
        $type = array_key_exists('itemtype', $row) ? $row['itemtype'] : Ticket::class;
        $tickets = self::storedID(array_key_exists('tickets_id', $row) ? $row['tickets_id'] : 0);
        $changes = self::storedID(array_key_exists('changes_id', $row) ? $row['changes_id'] : 0);
        if ($type === Ticket::class && $changes === 0) {
            return self::of(Ticket::class, $tickets);
        }
        if ($type === Change::class && $tickets === 0) {
            return self::of(Change::class, $changes);
        }
        throw new RuntimeException('Inconsistent ITIL parent reference.');
    }

    private static function storedID(mixed $id): int
    {
        if (
            !(is_int($id) || (is_string($id) && preg_match('/^(0|[1-9][0-9]{0,9})$/D', $id)))
            || (int)$id < 0 || (int)$id > 4294967295
        ) {
            throw new RuntimeException('Invalid ITIL parent identifier.');
        }
        return (int)$id;
    }

    public static function fromItem(CommonITILObject $item): self
    {
        return self::of($item::class, $item->getID());
    }

    public function storage(): array
    {
        return [
            'itemtype' => $this->type,
            'tickets_id' => $this->type === Ticket::class ? $this->id : 0,
            'changes_id' => $this->type === Change::class ? $this->id : 0,
        ];
    }

    public function criteria(): array
    {
        return $this->storage();
    }

    public function table(): string
    {
        return $this->type === Ticket::class ? 'glpi_tickets' : 'glpi_changes';
    }

    public function foreignKey(): string
    {
        return $this->type === Ticket::class ? 'tickets_id' : 'changes_id';
    }

    public function actorTable(): string
    {
        return $this->type === Ticket::class ? 'glpi_tickets_users' : 'glpi_changes_users';
    }

    /** @return class-string<\CommonDBTM> */
    public function nativeClass(string $kind): string
    {
        return match ($kind) {
            'followup' => ITILFollowup::class,
            'task' => $this->type === Ticket::class ? TicketTask::class : ChangeTask::class,
            'solution' => ITILSolution::class,
            'approval' => $this->type === Ticket::class ? TicketValidation::class : ChangeValidation::class,
            default => throw new RuntimeException('Invalid content type.'),
        };
    }

    public function nativeWhere(string $kind): array
    {
        return match ($kind) {
            'followup', 'solution' => ['itemtype' => $this->type, 'items_id' => $this->id],
            'task', 'approval' => [$this->foreignKey() => $this->id],
            default => throw new RuntimeException('Invalid content type.'),
        };
    }
}
