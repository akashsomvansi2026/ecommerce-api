<?php

declare(strict_types=1);

use App\Repositories\PortfolioRepository;
use Config\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/config/bootstrap.php';

$tables = [
    'BlogPosts' => [[], ['PublishedDate', 'CreatedAtUtc']],
    'Certifications' => [[], ['IssueDate', 'ExpiryDate']],
    'ChatbotAnalyticsEvents' => [['WasAnswered'], ['CreatedAtUtc']],
    'ChatbotConversations' => [['IsActive'], ['StartedAtUtc', 'EndedAtUtc', 'CreatedAtUtc', 'UpdatedAtUtc']],
    'ChatbotIntents' => [['IsActive'], ['CreatedAtUtc', 'UpdatedAtUtc']],
    'ChatbotKnowledgeItems' => [['IsActive'], ['CreatedAtUtc', 'UpdatedAtUtc']],
    'ChatbotLeads' => [['IsContacted'], ['ContactedAtUtc', 'CreatedAtUtc', 'UpdatedAtUtc']],
    'ContactMessages' => [['IsRead'], ['ReadAtUtc', 'CreatedAtUtc']],
    'Educations' => [[], ['StartDate', 'EndDate']],
    'Experiences' => [['IsCurrent'], ['StartDate', 'EndDate']],
    'Files' => [['IsDeleted', 'IsActive'], ['CreatedOn', 'ModifiedOn', 'DeletedOn']],
    'HrOutreachLogs' => [[], ['SentAtUtc']],
    'OnlineClasses' => [['IsPublished'], ['CreatedAt', 'UpdatedAt']],
    'Profiles' => [[], []],
    'Projects' => [['IsFeatured'], ['StartDate', 'EndDate', 'CreatedAtUtc', 'UpdatedAtUtc']],
    'Registrations' => [[], ['CreatedAtUtc', 'UpdatedAtUtc']],
    'ServiceOfferings' => [[], []],
    'SiteSettings' => [['ShowParticles', 'ShowMap'], []],
    'Skills' => [[], []],
    'Testimonials' => [[], ['CreatedAtUtc']],
    'Users' => [[], ['CreatedAt']],
    'VocabularyWords' => [[], ['CreatedAt', 'UpdatedAt']],
    'ChatbotConversationMessages' => [[], ['CreatedAtUtc']],
    'ChatbotQueries' => [['WasAnswered', 'IsReviewed'], ['CreatedAtUtc']],
    'ProjectTechnologies' => [[], []],
    'Children' => [['IsTrackingEnabled', 'IsCharging'], ['LastSyncAt', 'CreatedAt', 'UpdatedAt']],
    'EmergencyContacts' => [['Enabled'], ['CreatedAt']],
    'Geofences' => [['Enabled'], ['CreatedAt', 'UpdatedAt']],
    'Guardians' => [[], ['InvitedAtUtc']],
    'Notifications' => [['IsRead'], ['CreatedAt']],
    'PairingCodes' => [['IsUsed'], ['ExpiresAtUtc', 'CreatedAt']],
    'RefreshTokens' => [['IsRevoked'], ['ExpiresAt', 'CreatedAt']],
    'ChatbotFeedbacks' => [['IsPositive'], ['CreatedAtUtc']],
    'LatestLocations' => [[], ['UpdatedAtUtc']],
    'LocationPoints' => [[], ['RecordedAtUtc']],
    'SosEvents' => [[], ['TriggeredAtUtc', 'AcknowledgedAtUtc', 'ResolvedAtUtc']],
    'GeofenceChildren' => [[], []],
];
$dsn = getenv('PORTFOLIO_PG_DSN') ?: '';
$user = getenv('PORTFOLIO_PG_USER') ?: '';
$password = getenv('PORTFOLIO_PG_PASSWORD');
if (!str_starts_with($dsn, 'pgsql:') || $user === '') {
    fwrite(STDERR, "Set PORTFOLIO_PG_DSN and PORTFOLIO_PG_USER before running the importer.\n");
    exit(1);
}
$apply = count($argv) === 2 && $argv[1] === '--apply';
if (!$apply && count($argv) !== 1) {
    fwrite(STDERR, "Usage: php database/import-portfolio.php [--apply]\n");
    exit(1);
}

try {
    $source = new PDO($dsn, $user, $password === false ? null : $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $source->beginTransaction();
    $source->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
    $source->exec("SET LOCAL TIME ZONE 'UTC'");
    $destination = new PortfolioRepository(Database::connect());

    $destination->transaction(function () use ($source, $destination, $tables, $apply) {
        foreach ($tables as $name => $_types) {
            $table = PortfolioRepository::table($name);
            if ($destination->one("SELECT 1 FROM $table LIMIT 1")) {
                throw new RuntimeException("Destination table $table already contains rows. Import requires empty portfolio tables.");
            }
        }
        foreach ($tables as $name => [$booleans, $dates]) {
            $count = 0;
                $key = $name === 'LatestLocations' ? 'ChildId' : ($name === 'GeofenceChildren' ? 'GeofenceId' : 'Id');
            $cursor = $source->query('SELECT * FROM "' . $name . '" ORDER BY "' . $key . '"');
            while ($row = $cursor->fetch()) {
                if ($name === 'RefreshTokens') {
                    $row['Token'] = hash('sha256', $row['Token']);
                }
                if ($name === 'Files') {
                    $path = parse_url($row['PublicUrl'], PHP_URL_PATH);
                    if (is_string($path) && preg_match('~^/uploads/([a-z0-9_-]+/(?:[0-9]{4}/[0-9]{2}/)?[a-f0-9]{32}\.[a-z0-9]+)$~D', $path, $match)) {
                        $row['StoragePath'] = $match[1];
                        $row['PublicUrl'] = $path;
                    }
                }
                foreach ($booleans as $field) {
                    if ($row[$field] !== null) {
                        $row[$field] = in_array($row[$field], ['t', true, 1, '1'], true);
                    }
                }
                foreach ($dates as $field) {
                    if ($row[$field] !== null) {
                        $row[$field] = (new DateTimeImmutable($row[$field]))
                            ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
                    }
                }
                if ($apply) {
                    $destination->insert($name, $row);
                }
                $count++;
            }
            echo $name, ': ', $count, PHP_EOL;
        }
    });
    $source->commit();
    echo $apply ? "Import committed.\n" : "Dry run completed. No records were written.\n";
} catch (Throwable $error) {
    $message = $error instanceof PDOException
        ? 'Database operation failed (SQLSTATE ' . $error->getCode() . '). Verify access, schema and data in a protected console.'
        : $error->getMessage();
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
