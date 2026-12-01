<?php

declare(strict_types=1);

namespace App\Realtime;

use App\Exceptions\PortfolioException;
use App\Services\PortfolioAuthService;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Message;
use Psr\Http\Message\RequestInterface;
use Ratchet\ConnectionInterface;
use Ratchet\Http\HttpServerInterface;
use SplObjectStorage;

final class UpgradeGate implements HttpServerInterface
{
    private SplObjectStorage $accepted;

    public function __construct(
        private HttpServerInterface $server,
        private PortfolioAuthService $auth,
        private array $origins
    ) {
        $this->accepted = new SplObjectStorage();
    }

    public function onOpen(ConnectionInterface $connection, ?RequestInterface $request = null): void
    {
        try {
            if (!$request || $request->getMethod() !== 'GET' || $request->getUri()->getPath() !== '/api/realtime') {
                throw new PortfolioException(404, 'Route not found.');
            }
            if (strtolower($request->getHeaderLine('Upgrade')) !== 'websocket') {
                throw new PortfolioException(400, 'WebSocket connection required.');
            }
            $origin = $request->getHeaderLine('Origin');
            if ($origin !== '' && !in_array($origin, $this->origins, true)) {
                throw new PortfolioException(403, 'Origin is not allowed.');
            }
            if (count($this->accepted) >= 128) {
                throw new PortfolioException(503, 'Realtime connection capacity reached.');
            }
            $protocols = array_map('trim', explode(',', $request->getHeaderLine('Sec-WebSocket-Protocol')));
            if (!in_array('json', $protocols, true)) {
                throw new PortfolioException(400, 'The json WebSocket subprotocol is required.');
            }
            parse_str($request->getUri()->getQuery(), $query);
            $token = $query['token'] ?? null;
            if ($token !== null && !is_string($token)) {
                throw new PortfolioException(401, 'Invalid or expired token.');
            }
            $header = $token === null ? $request->getHeaderLine('Authorization') : "Bearer $token";
            $user = $this->auth->authenticate(false, $header);
            $connection->portfolioUser = (int) $user['Id'];
            $connection->portfolioExpiry = $user['AccessTokenExpiresAt'];
            $this->accepted->attach($connection);
            $this->server->onOpen($connection, $request);
        } catch (PortfolioException $error) {
            $this->reject($connection, $error->status, $error->getMessage());
        } catch (\Throwable $error) {
            error_log('Realtime authorization failed: ' . $error::class . ' ' . $error->getCode());
            $this->reject($connection, 500, 'Unable to open realtime connection.');
        }
    }

    public function onMessage(ConnectionInterface $from, $message): void
    {
        if ($this->accepted->contains($from)) {
            $this->server->onMessage($from, $message);
        }
    }

    public function onClose(ConnectionInterface $connection): void
    {
        if ($this->accepted->contains($connection)) {
            $this->accepted->detach($connection);
            $this->server->onClose($connection);
        }
    }

    public function onError(ConnectionInterface $connection, \Exception $error): void
    {
        if ($this->accepted->contains($connection)) {
            $this->server->onError($connection, $error);
        }
        $connection->close();
    }

    private function reject(ConnectionInterface $connection, int $status, string $message): void
    {
        $data = json_encode(['success' => false, 'message' => $message, 'data' => null, 'errors' => [],
            'statusCode' => $status, 'timestamp' => gmdate('Y-m-d\TH:i:s\Z')], JSON_THROW_ON_ERROR);
        $reply = new Response($status, ['Content-Type' => 'application/json; charset=utf-8',
            'Content-Length' => (string) strlen($data), 'Connection' => 'close', 'Cache-Control' => 'no-store'], $data);
        $connection->send(Message::toString($reply));
        $connection->close();
    }
}
