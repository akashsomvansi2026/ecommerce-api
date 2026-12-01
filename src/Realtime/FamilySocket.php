<?php

declare(strict_types=1);

namespace App\Realtime;

use App\Repositories\PortfolioRepository;
use Ratchet\ConnectionInterface;
use Ratchet\MessageComponentInterface;
use Ratchet\WebSocket\WsServerInterface;
use SplObjectStorage;

final class FamilySocket implements MessageComponentInterface, WsServerInterface
{
    private SplObjectStorage $connections;
    private array $seen = [];

    public function __construct(private PortfolioRepository $repository)
    {
        $this->connections = new SplObjectStorage();
    }

    public function getSubProtocols(): array
    {
        return ['json'];
    }

    public function onOpen(ConnectionInterface $connection): void
    {
        $this->connections->attach($connection, ['owner' => $connection->portfolioUser,
            'expires' => $connection->portfolioExpiry, 'children' => [], 'lastSubscribe' => 0.0]);
        $this->send($connection, 'presence', ['connected' => true]);
    }

    public function onMessage(ConnectionInterface $from, $message): void
    {
        if (!$this->connections->contains($from)) {
            return;
        }
        $state = $this->connections[$from];
        if (strlen($message) > 8192 || $state['expires'] <= time()) {
            $from->close();
            return;
        }
        $json = json_decode($message, true);
        if (($json['action'] ?? null) !== 'subscribe' || !is_array($json['childIds'] ?? null)
            || !array_is_list($json['childIds']) || count($json['childIds']) > 100
            || microtime(true) - $state['lastSubscribe'] < 0.25) {
            return;
        }
        $state['lastSubscribe'] = microtime(true);
        $ids = [];
        foreach ($json['childIds'] as $id) {
            if ((is_int($id) || is_string($id)) && filter_var($id, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 2147483647],
            ])) {
                $ids[] = (int) $id;
            }
        }
        $ids = array_values(array_unique($ids));
        $state['children'] = [];
        if ($ids) {
            $parameters = implode(', ', array_fill(0, count($ids), '?'));
            try {
                $rows = $this->repository->all(
                    "SELECT Id FROM portfolio_Children WHERE ParentUserId = ? AND Id IN ($parameters)",
                    [$state['owner'], ...$ids]
                );
                $state['children'] = array_fill_keys(array_column($rows, 'Id'), true);
            } catch (\Throwable $error) {
                error_log('Realtime subscription validation failed: ' . $error::class . ' ' . $error->getCode());
                $from->close();
                return;
            }
        }
        $this->connections[$from] = $state;
    }

    public function onClose(ConnectionInterface $connection): void
    {
        $this->connections->detach($connection);
    }

    public function onError(ConnectionInterface $connection, \Exception $error): void
    {
        $connection->close();
    }

    public function dispatch(): void
    {
        $now = time();
        foreach ($this->connections as $connection) {
            if ($this->connections[$connection]['expires'] <= $now) {
                $connection->close();
            }
        }
        try {
            $rows = $this->repository->all(
                'SELECT e.Id, e.ParentUserId, e.ChildId, e.EventType, e.PayloadJson FROM portfolio_realtime_events e
                 JOIN portfolio_Children c ON c.Id = e.ChildId AND c.ParentUserId = e.ParentUserId
                 WHERE e.CreatedAtUtc >= UTC_TIMESTAMP(6) - INTERVAL 30 SECOND ORDER BY e.Id DESC LIMIT 1000'
            );
        } catch (\Throwable $error) {
            error_log('Realtime event read failed: ' . $error::class . ' ' . $error->getCode());
            return;
        }
        $current = [];
        foreach (array_reverse($rows) as $row) {
            $id = (int) $row['Id'];
            $current[$id] = true;
            if (isset($this->seen[$id])) {
                continue;
            }
            $payload = json_decode($row['PayloadJson'], true);
            if (!is_array($payload)) {
                continue;
            }
            foreach ($this->connections as $connection) {
                $state = $this->connections[$connection];
                if ($state['expires'] > $now && $state['owner'] === (int) $row['ParentUserId']
                    && isset($state['children'][$row['ChildId']])) {
                    $this->send($connection, $row['EventType'], $payload);
                }
            }
        }
        $this->seen = $current;
    }

    private function send(ConnectionInterface $connection, string $event, array $data): void
    {
        $connection->send(json_encode(['type' => $event, 'data' => $data], JSON_THROW_ON_ERROR));
    }
}
