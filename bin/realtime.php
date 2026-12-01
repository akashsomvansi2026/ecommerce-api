<?php

declare(strict_types=1);

use App\Realtime\FamilySocket;
use App\Realtime\UpgradeGate;
use App\Repositories\PortfolioRepository;
use App\Services\PortfolioAuthService;
use Config\Database;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;
use Ratchet\WebSocket\WsServer;
use React\EventLoop\Loop;
use React\Socket\SocketServer;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/config/bootstrap.php';

$port = filter_var($_ENV['PORTFOLIO_REALTIME_PORT'] ?? '8086', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1024, 'max_range' => 65535],
]);
if (!$port) {
    throw new RuntimeException('Invalid PORTFOLIO_REALTIME_PORT.');
}
$origins = array_map('trim', explode(',', $_ENV['PORTFOLIO_CORS_ORIGINS'] ?? ''));
$repository = new PortfolioRepository(Database::connect());
$repository->one('SELECT Id FROM portfolio_realtime_events LIMIT 1');
$loop = Loop::get();
$address = $_ENV['PORTFOLIO_REALTIME_BIND'] ?? '127.0.0.1';
if (!filter_var($address, FILTER_VALIDATE_IP)) {
    throw new RuntimeException('Invalid PORTFOLIO_REALTIME_BIND.');
}
$host = str_contains($address, ':') ? "[$address]" : $address;
$listener = new SocketServer("$host:$port", [], $loop);
$family = new FamilySocket($repository);

$websocket = new WsServer($family);
$websocket->enableKeepAlive($loop);
$front = new UpgradeGate($websocket, new PortfolioAuthService($repository), $origins);
$server = new IoServer(new HttpServer($front), $listener, $loop);
$family->dispatch();
$loop->addPeriodicTimer(0.5, $family->dispatch(...));
echo "Portfolio realtime listening on $host:$port\n";
$server->run();
