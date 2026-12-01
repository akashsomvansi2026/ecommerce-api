<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\PortfolioException;
use App\Helpers\PortfolioInput;
use App\Repositories\PortfolioRepository;
use PDOException;
use stdClass;

final class FamilyService
{
    public function __construct(private PortfolioRepository $repository, private int $owner) {}

    public function children(): array
    {
        return array_map($this->childDto(...), $this->ownedList('Children', 'CreatedAt DESC'));
    }

    public function child(int $id): array
    {
        return $this->childDto($this->owned('Children', $id, 'Child'));
    }

    public function pairCode(array $body): array
    {
        $validated = PortfolioInput::validate($body, ['ExpiresInSeconds' => ['int', 0, 300]]);
        $seconds = $validated['ExpiresInSeconds'] <= 0 ? 300 : min(3600, $validated['ExpiresInSeconds']);
        $expiry = gmdate('Y-m-d H:i:s', time() + $seconds);
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = '';
            for ($index = 0; $index < 6; $index++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
            try {
                $this->repository->insert('PairingCodes', [
                    'ParentUserId' => $this->owner, 'Code' => $code, 'ExpiresAtUtc' => $expiry,
                    'IsUsed' => false, 'CreatedAt' => self::now(),
                ]);
                return ['code' => $code, 'expiresAt' => self::iso($expiry), 'qrPayload' => 'childtracker:pair:' . $code];
            } catch (PDOException $error) {
                if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                    throw $error;
                }
            }
        }
        throw new PortfolioException(503, 'Could not generate a pairing code.');
    }

    public function pair(array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'Code' => ['required', 20, null], 'Name' => ['?string', 100, null],
        ]);
        return $this->repository->transaction(function () use ($fields) {
            $pairing = $this->repository->one('SELECT Id FROM portfolio_PairingCodes
                WHERE ParentUserId = ? AND Code = ? AND IsUsed = 0 AND ExpiresAtUtc > UTC_TIMESTAMP(6) FOR UPDATE',
                [$this->owner, trim($fields['Code'])]
            );
            if (!$pairing) {
                throw new PortfolioException(400, 'Invalid or expired pairing code.');
            }
            $this->repository->update('PairingCodes', $pairing['Id'], ['IsUsed' => true]);
            $id = $this->repository->insert('Children', [
                'ParentUserId' => $this->owner, 'Name' => trim($fields['Name'] ?? '') ?: 'Child',
                'IsTrackingEnabled' => true, 'CreatedAt' => self::now(), 'UpdatedAt' => self::now(),
            ]);
            return $this->child($id);
        });
    }

    public function renameChild(int $id, array $body): array
    {
        $fields = PortfolioInput::validate($body, ['Name' => ['required', 100, null]]);
        $this->owned('Children', $id, 'Child');
        $this->repository->update('Children', $id, ['Name' => trim($fields['Name']), 'UpdatedAt' => self::now()]);
        return $this->child($id);
    }

    public function removeChild(int $id): void
    {
        $this->deleteOwned('Children', $id, 'Child');
    }

    public function toggle(string $table, int $id, array $body): void
    {
        $tracking = $table === 'Children';
        $this->owned($table, $id, $tracking ? 'Child' : 'Geofence');
        $fields = PortfolioInput::validate($body, ['Enabled' => ['bool', 0, false]]);
        $this->repository->update($table, $id, [
            ($tracking ? 'IsTrackingEnabled' : 'Enabled') => $fields['Enabled'],
            'UpdatedAt' => self::now(),
        ]);
    }

    public function latestLocation(int $id): ?array
    {
        $this->owned('Children', $id, 'Child');
        $row = $this->repository->one('SELECT * FROM portfolio_LatestLocations WHERE ChildId = ?', [$id]);
        if (!$row) {
            return null;
        }
        return [
            'childId' => $id, 'location' => self::point($row), 'accuracy' => $row['AccuracyMeters'],
            'speed' => $row['SpeedMps'], 'heading' => $row['Heading'], 'address' => $row['Address'],
            'timestamp' => self::iso($row['UpdatedAtUtc']), 'battery' => null, 'isCharging' => null,
            'networkType' => null, 'trackingStatus' => 'active',
            'deviceOnline' => strtotime($row['UpdatedAtUtc'] . ' UTC') > time() - 300,
        ];
    }

    public function history(int $id, array $query): array
    {
        $this->owned('Children', $id, 'Child');
        $dates = PortfolioInput::validate(array_change_key_case($query), [
            'From' => ['?date', 0, null], 'To' => ['?date', 0, null],
        ]);
        $limit = max(1, min(5000, self::queryInt($query['limit'] ?? 2000)));
        $rows = $this->repository->all('SELECT * FROM portfolio_LocationPoints
            WHERE ChildId = ? AND RecordedAtUtc BETWEEN ? AND ? ORDER BY RecordedAtUtc, Id LIMIT ?',
            [$id, $dates['From'] ?? gmdate('Y-m-d H:i:s', time() - 86400), $dates['To'] ?? self::now(), $limit]
        );
        $points = [];
        $distance = 0;
        $places = [];
        foreach ($rows as $row) {
            $point = self::point($row);
            if ($points) {
                $distance += self::distance($points[count($points) - 1]['location'], $point);
            }
            if (!$places || self::distance($places[count($places) - 1], $point) >= 100) {
                $places[] = $point;
            }
            $points[] = ['location' => $point, 'timestamp' => self::iso($row['RecordedAtUtc']),
                'address' => $row['Address'], 'accuracy' => $row['AccuracyMeters'], 'speed' => $row['SpeedMps']];
        }
        $summary = null;
        if ($points) {
            $start = $points[0];
            $end = $points[count($points) - 1];
            $summary = ['distanceMeters' => round($distance, 2), 'startPoint' => $start['location'], 'endPoint' => $end['location'],
                'startTime' => $start['timestamp'], 'endTime' => $end['timestamp'], 'places' => $places];
        }
        return ['points' => $points, 'summary' => $summary];
    }

    public function ingestLocation(int $id, array $data): array
    {
        $coordinates = self::coordinates((object) $data);
        $fields = PortfolioInput::validate(array_change_key_case($data), [
            'DeviceId' => ['?string', 200, null], 'Address' => ['?string', 1000, null],
            'Accuracy' => ['?decimal', 0, null], 'Speed' => ['?decimal', 0, null],
            'Heading' => ['?decimal', 0, null],
        ]);
        if (($fields['Accuracy'] ?? 0) < 0 || ($fields['Speed'] ?? 0) < 0
            || ($fields['Heading'] ?? 0) < 0 || ($fields['Heading'] ?? 0) > 360) {
            throw new PortfolioException(400, 'Invalid location accuracy, speed or heading.');
        }
        return $this->repository->transaction(function () use ($id, $coordinates, $fields) {
            $child = $this->owned('Children', $id, 'Child', true);
            if (!$child['IsTrackingEnabled']) {
                throw new PortfolioException(409, 'Location tracking is disabled.');
            }
            if ($child['DeviceId'] !== null && $fields['DeviceId'] !== null
                && $child['DeviceId'] !== $fields['DeviceId']) {
                throw new PortfolioException(403, 'Device does not match the child profile.');
            }
            $previous = $this->repository->one('SELECT * FROM portfolio_LatestLocations WHERE ChildId = ?', [$id]);
            $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
            $location = $coordinates + [
                'AccuracyMeters' => $fields['Accuracy'], 'SpeedMps' => $fields['Speed'],
                'Heading' => $fields['Heading'], 'Address' => $fields['Address'],
            ];
            $this->repository->insert('LocationPoints', $location + ['ChildId' => $id, 'RecordedAtUtc' => $now]);
            if ($previous) {
                $this->repository->run('UPDATE portfolio_LatestLocations SET Latitude = ?, Longitude = ?,
                    AccuracyMeters = ?, SpeedMps = ?, Heading = ?, Address = ?, UpdatedAtUtc = ? WHERE ChildId = ?',
                    [...array_values($location), $now, $id]
                );
            } else {
                $this->repository->insert('LatestLocations', $location + ['ChildId' => $id, 'UpdatedAtUtc' => $now]);
            }
            $this->repository->update('Children', $id, [
                'LastSyncAt' => $now, 'UpdatedAt' => $now, 'DeviceId' => $fields['DeviceId'] ?? $child['DeviceId'],
            ]);
            if ($previous) {
                $this->checkGeofences($child, $previous, $location, $now);
            }
            $result = $this->latestLocation($id);
            $this->publish($id, 'location', $result);
            return $result;
        });
    }

    private function checkGeofences(array $child, array $previous, array $location, string $now): void
    {
        $fences = $this->repository->all('SELECT g.* FROM portfolio_Geofences g
            JOIN portfolio_GeofenceChildren link ON link.GeofenceId = g.Id
            WHERE link.ChildId = ? AND g.ParentUserId = ? AND g.Enabled = 1', [$child['Id'], $this->owner]);
        $before = self::point($previous);
        $current = self::point($location);
        foreach ($fences as $fence) {
            $center = self::point($fence);
            $wasInside = self::distance($center, $before) <= $fence['RadiusMeters'];
            $inside = self::distance($center, $current) <= $fence['RadiusMeters'];
            if ($wasInside === $inside) {
                continue;
            }
            $type = $inside ? 'entered' : 'exited';
            $payload = [
                'id' => bin2hex(random_bytes(16)), 'geofenceId' => (string) $fence['Id'],
                'geofenceName' => $fence['Name'], 'childId' => (string) $child['Id'],
                'childName' => $child['Name'], 'type' => $type, 'timestamp' => self::iso($now),
                'address' => $location['Address'],
            ];
            $verb = $inside ? 'reached' : 'left';
            $this->repository->insert('Notifications', [
                'ParentUserId' => $this->owner, 'ChildId' => $child['Id'], 'ChildName' => $child['Name'],
                'Title' => $child['Name'] . " $type " . $fence['Name'],
                'Body' => $child['Name'] . " $verb " . $fence['Name'] . '.',
                'Category' => 'geofence', 'IsRead' => false,
                'PayloadJson' => json_encode($payload, JSON_THROW_ON_ERROR), 'CreatedAt' => $now,
            ]);
            $this->publish($child['Id'], 'geofence', $payload);
        }
    }

    private function publish(int $child, string $type, array $payload): void
    {
        $this->repository->run(
            'INSERT INTO portfolio_realtime_events (ParentUserId, ChildId, EventType, PayloadJson, CreatedAtUtc)
             VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6))',
            [$this->owner, $child, $type, json_encode($payload, JSON_THROW_ON_ERROR)]
        );
    }

    public function geofences(): array
    {
        return array_map($this->geofenceDto(...), $this->ownedList('Geofences', 'CreatedAt DESC'));
    }

    public function saveGeofence(?int $id, array $body): array
    {
        $fields = PortfolioInput::validate($body, [
            'Name' => [$id === null ? 'required' : '?required', 200, null],
            'Address' => ['?string', 500, null], 'Enabled' => ['?bool', 0, null],
        ]);
        $fields = array_filter($fields, static fn ($value) => $value !== null);
        $center = $body['center'] ?? null;
        if ($id === null || $center !== null) {
            $fields += self::coordinates($center);
        }
        $radius = $body['radiusmeters'] ?? ($id === null ? 200 : null);
        if ($radius !== null) {
            if ((!is_int($radius) && !is_float($radius)) || $radius < 1 || $radius > 100000) {
                throw new PortfolioException(400, 'Invalid geofence radius.');
            }
            $fields['RadiusMeters'] = $radius;
        }
        $children = $body['childids'] ?? ($id === null ? [] : null);
        if ($children !== null && (!is_array($children) || !array_is_list($children) || count($children) > 100
            || count(array_filter($children, static fn ($id) => is_int($id) && $id > 0)) !== count($children))) {
            throw new PortfolioException(400, 'Invalid child IDs.');
        }
        return $this->repository->transaction(function () use ($id, $fields, $children) {
            $fields['UpdatedAt'] = self::now();
            if ($id === null) {
                unset($fields['Enabled']);
                $id = $this->repository->insert('Geofences', $fields + [
                    'ParentUserId' => $this->owner, 'Enabled' => true, 'CreatedAt' => self::now(),
                ]);
            } else {
                $this->owned('Geofences', $id, 'Geofence', true);
                $this->repository->update('Geofences', $id, $fields);
            }
            if ($children !== null) {
                $this->repository->run('DELETE FROM portfolio_GeofenceChildren WHERE GeofenceId = ?', [$id]);
                foreach (array_unique($children) as $child) {
                    $this->repository->run('INSERT INTO portfolio_GeofenceChildren (GeofenceId, ChildId)
                        SELECT ?, Id FROM portfolio_Children WHERE ParentUserId = ? AND Id = ?',
                        [$id, $this->owner, $child]
                    );
                }
            }
            return $this->geofenceDto($this->owned('Geofences', $id, 'Geofence'));
        });
    }

    public function deleteGeofence(int $id): void
    {
        $this->deleteOwned('Geofences', $id, 'Geofence');
    }

    public function emergencyContacts(): array
    {
        return array_map($this->contactDto(...), $this->ownedList('EmergencyContacts', 'Priority, CreatedAt'));
    }

    public function saveEmergencyContact(?int $id, array $body): array
    {
        $required = $id === null ? 'required' : '?required';
        $fields = PortfolioInput::validate($body, [
            'Name' => [$required, 100, null], 'Phone' => [$required, 20, null],
            'Relationship' => ['?string', 100, null], 'Priority' => ['?int', 0, null],
            'Enabled' => ['?bool', 0, null],
        ]);
        $fields = array_filter($fields, static fn ($value) => $value !== null);
        if (isset($fields['Priority']) && $fields['Priority'] < 1) {
            unset($fields['Priority']);
        }
        if ($id === null) {
            unset($fields['Enabled']);
            $id = $this->repository->insert('EmergencyContacts', $fields + [
                'ParentUserId' => $this->owner, 'CreatedAt' => self::now(), 'Enabled' => true, 'Priority' => 1,
            ]);
        } elseif ($fields) {
            $this->owned('EmergencyContacts', $id, 'Emergency contact');
            $this->repository->update('EmergencyContacts', $id, $fields);
        }
        return $this->contactDto($this->owned('EmergencyContacts', $id, 'Emergency contact'));
    }

    public function deleteEmergencyContact(int $id): void
    {
        $this->deleteOwned('EmergencyContacts', $id, 'Emergency contact');
    }

    public function guardians(): array
    {
        return array_map($this->guardianDto(...), $this->ownedList('Guardians', 'InvitedAtUtc DESC'));
    }

    public function saveGuardian(?int $id, array $body): array
    {
        $fields = PortfolioInput::validate($body, ['Permissions' => ['?list', 100, []]]);
        $permissions = json_encode($fields['Permissions'] ?? [], JSON_THROW_ON_ERROR);
        if ($id !== null) {
            $this->owned('Guardians', $id, 'Guardian');
            $this->repository->update('Guardians', $id, ['PermissionsJson' => $permissions]);
            return $this->guardianDto($this->owned('Guardians', $id, 'Guardian'));
        }
        $email = strtolower(PortfolioInput::validate($body, ['Email' => ['email', 255, null]])['Email']);
        return $this->repository->transaction(function () use ($email, $permissions) {
            $this->repository->one('SELECT Id FROM portfolio_Users WHERE Id = ? FOR UPDATE', [$this->owner]);
            if ($this->repository->one(
                "SELECT Id FROM portfolio_Guardians WHERE OwnerUserId = ? AND Email = ? AND Status <> 'removed'",
                [$this->owner, $email]
            )) {
                throw new PortfolioException(400, 'A guardian with this email is already invited.');
            }
            $id = $this->repository->insert('Guardians', [
                'OwnerUserId' => $this->owner, 'Name' => explode('@', $email, 2)[0], 'Email' => $email,
                'Status' => 'pending', 'InvitedAtUtc' => self::now(), 'PermissionsJson' => $permissions,
            ]);
            return $this->guardianDto($this->owned('Guardians', $id, 'Guardian'));
        });
    }

    public function deleteGuardian(int $id): void
    {
        $this->deleteOwned('Guardians', $id, 'Guardian');
    }

    public function sosEvents(array $query): array
    {
        $status = PortfolioInput::validate(array_change_key_case($query), ['Status' => ['?string', 20, null]])['Status'];
        $limit = max(1, min(500, self::queryInt($query['limit'] ?? 50)));
        $condition = $status ? ' AND s.Status = ?' : '';
        $values = $status ? [$this->owner, $status, $limit] : [$this->owner, $limit];
        return array_map($this->sosDto(...), $this->repository->all(
            "SELECT s.* FROM portfolio_SosEvents s JOIN portfolio_Children c ON c.Id = s.ChildId
             WHERE c.ParentUserId = ?$condition ORDER BY s.TriggeredAtUtc DESC, s.Id DESC LIMIT ?",
            $values
        ));
    }

    public function triggerSos(int $id, array $body): array
    {
        $coordinates = self::coordinates($body['location'] ?? null);
        $fields = PortfolioInput::validate($body, [
            'Address' => ['?string', 500, null], 'Battery' => ['?percent', 0, null],
        ]);
        return $this->repository->transaction(function () use ($id, $coordinates, $fields) {
            $child = $this->owned('Children', $id, 'Child', true);
            $event = $this->repository->insert('SosEvents', $coordinates + $fields + [
                'ChildId' => $id, 'ChildName' => $child['Name'], 'TriggeredAtUtc' => self::now(), 'Status' => 'active',
            ]);
            $this->repository->insert('Notifications', [
                'ParentUserId' => $this->owner, 'ChildId' => $id, 'ChildName' => $child['Name'],
                'Title' => 'SOS Alert', 'Body' => $child['Name'] . ' triggered an SOS.',
                'Category' => 'sos', 'IsRead' => false, 'CreatedAt' => self::now(),
            ]);
            $result = $this->sosDto($this->sos($event));
            $this->publish($id, 'sos', $result);
            return $result;
        });
    }

    public function updateSos(int $id, array $body): array
    {
        $status = PortfolioInput::validate($body, ['Status' => ['required', 20, 'acknowledged']])['Status'];
        $status = strtolower(trim($status));
        if (!in_array($status, ['active', 'acknowledged', 'resolved', 'expired'], true)) {
            throw new PortfolioException(404, 'Invalid SOS status.');
        }
        return $this->repository->transaction(function () use ($id, $status) {
            $sos = $this->sos($id, true);
            $fields = ['Status' => $status];
            if ($status === 'acknowledged' && $sos['AcknowledgedAtUtc'] === null) {
                $fields['AcknowledgedAtUtc'] = self::now();
            }
            if ($status === 'resolved' && $sos['ResolvedAtUtc'] === null) {
                $fields['ResolvedAtUtc'] = self::now();
            }
            $this->repository->update('SosEvents', $id, $fields);
            return $this->sosDto($this->sos($id));
        });
    }

    public function notifications(array $query): array
    {
        $page = max(0, min(100000, self::queryInt($query['page'] ?? 0)));
        $limit = self::queryInt($query['limit'] ?? 50);
        $limit = $limit <= 0 ? 50 : min($limit, 200);
        $total = (int) $this->repository->one(
            'SELECT COUNT(*) AS total FROM portfolio_Notifications WHERE ParentUserId = ?',
            [$this->owner]
        )['total'];
        $rows = $this->repository->all(
            'SELECT * FROM portfolio_Notifications WHERE ParentUserId = ? ORDER BY CreatedAt DESC, Id DESC LIMIT ? OFFSET ?',
            [$this->owner, $limit, $page * $limit]
        );
        $items = array_map(static function (array $row): array {
            unset($row['ParentUserId']);
            $row['Payload'] = $row['PayloadJson'] ? json_decode($row['PayloadJson']) : null;
            $row['CreatedAt'] = self::iso($row['CreatedAt']);
            unset($row['PayloadJson']);
            return PortfolioContentService::dto($row);
        }, $rows);
        return ['items' => $items, 'page' => $page, 'hasMore' => ($page + 1) * $limit < $total, 'total' => $total];
    }

    public function markNotification(?int $id): void
    {
        if ($id === null) {
            $this->repository->run('UPDATE portfolio_Notifications SET IsRead = 1 WHERE ParentUserId = ?', [$this->owner]);
        } else {
            $this->owned('Notifications', $id, 'Notification');
            $this->repository->update('Notifications', $id, ['IsRead' => true]);
        }
    }

    private function owned(string $name, int $id, string $label, bool $lock = false): array
    {
        $table = PortfolioRepository::table($name);
        $owner = $name === 'Guardians' ? 'OwnerUserId' : 'ParentUserId';
        return $this->repository->one("SELECT * FROM $table WHERE Id = ? AND $owner = ?" . ($lock ? ' FOR UPDATE' : ''), [$id, $this->owner])
            ?? throw new PortfolioException(404, "$label not found.");
    }

    private function ownedList(string $name, string $order): array
    {
        $table = PortfolioRepository::table($name);
        $owner = $name === 'Guardians' ? 'OwnerUserId' : 'ParentUserId';
        return $this->repository->all("SELECT * FROM $table WHERE $owner = ? ORDER BY $order, Id", [$this->owner]);
    }

    private function deleteOwned(string $name, int $id, string $label): void
    {
        $table = PortfolioRepository::table($name);
        $owner = $name === 'Guardians' ? 'OwnerUserId' : 'ParentUserId';
        if (!$this->repository->run("DELETE FROM $table WHERE Id = ? AND $owner = ?", [$id, $this->owner])->rowCount()) {
            throw new PortfolioException(404, "$label not found.");
        }
    }

    private function sos(int $id, bool $lock = false): array
    {
        return $this->repository->one(
            'SELECT s.* FROM portfolio_SosEvents s JOIN portfolio_Children c ON c.Id = s.ChildId
             WHERE s.Id = ? AND c.ParentUserId = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$id, $this->owner]
        ) ?? throw new PortfolioException(404, 'SOS event not found.');
    }

    private function childDto(array $row): array
    {
        $deviceFields = array_flip(['DeviceId', 'DeviceName', 'Platform', 'AppVersion', 'Battery', 'IsCharging', 'NetworkType', 'LastSyncAt']);
        $device = array_intersect_key($row, $deviceFields);
        $row = array_diff_key($row, $deviceFields);
        unset($row['ParentUserId']);
        $device['IsCharging'] = $device['IsCharging'] === null ? null : (bool) $device['IsCharging'];
        $device['LastSyncAt'] = self::iso($device['LastSyncAt']);
        $row['Device'] = PortfolioContentService::dto($device);
        $row['IsTrackingEnabled'] = (bool) $row['IsTrackingEnabled'];
        return self::withDates($row, 'CreatedAt', 'UpdatedAt');
    }

    private function geofenceDto(array $row): array
    {
        $row['Center'] = self::point($row);
        $row['ChildIds'] = array_column($this->repository->all(
            'SELECT ChildId FROM portfolio_GeofenceChildren WHERE GeofenceId = ? ORDER BY ChildId', [$row['Id']]
        ), 'ChildId');
        $row['Enabled'] = (bool) $row['Enabled'];
        unset($row['ParentUserId'], $row['Latitude'], $row['Longitude']);
        return self::withDates($row, 'CreatedAt', 'UpdatedAt');
    }

    private function contactDto(array $row): array
    {
        unset($row['ParentUserId']);
        $row['Enabled'] = (bool) $row['Enabled'];
        return self::withDates($row, 'CreatedAt');
    }

    private function guardianDto(array $row): array
    {
        $row['Permissions'] = json_decode($row['PermissionsJson'], true) ?: [];
        $row['InvitedAt'] = $row['InvitedAtUtc'];
        unset($row['OwnerUserId'], $row['PermissionsJson'], $row['InvitedAtUtc']);
        return self::withDates($row, 'InvitedAt');
    }

    private function sosDto(array $row): array
    {
        $row['Location'] = $row['Latitude'] !== null ? self::point($row) : null;
        foreach (['TriggeredAt', 'AcknowledgedAt', 'ResolvedAt'] as $field) {
            $row[$field] = self::iso($row[$field . 'Utc']);
            unset($row[$field . 'Utc']);
        }
        unset($row['Latitude'], $row['Longitude']);
        return PortfolioContentService::dto($row);
    }

    private static function coordinates(mixed $point): array
    {
        $lat = $point instanceof stdClass ? ($point->lat ?? null) : null;
        $lng = $point instanceof stdClass ? ($point->lng ?? null) : null;
        if ((!is_int($lat) && !is_float($lat)) || (!is_int($lng) && !is_float($lng)) || abs($lat) > 90 || abs($lng) > 180) {
            throw new PortfolioException(400, 'Invalid coordinates.');
        }
        return ['Latitude' => $lat, 'Longitude' => $lng];
    }

    private static function point(array $row): array
    {
        return ['lat' => (float) $row['Latitude'], 'lng' => (float) $row['Longitude']];
    }

    private static function distance(array $start, array $end): float
    {
        $lat = deg2rad($end['lat'] - $start['lat']);
        $lng = deg2rad($end['lng'] - $start['lng']);
        $a = sin($lat / 2) ** 2 + cos(deg2rad($start['lat'])) * cos(deg2rad($end['lat'])) * sin($lng / 2) ** 2;
        return 12742000 * asin(min(1, sqrt($a)));
    }

    private static function queryInt(mixed $value): int
    {
        $valid = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;
        return $valid === false ? throw new PortfolioException(400, 'Invalid numeric parameter.') : $valid;
    }

    private static function withDates(array $row, string ...$fields): array
    {
        foreach ($fields as $field) {
            $row[$field] = self::iso($row[$field]);
        }
        return PortfolioContentService::dto($row);
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
    }

    private static function iso(?string $value): ?string
    {
        return $value === null ? null : str_replace(' ', 'T', $value) . 'Z';
    }
}
