<?php

declare(strict_types=1);

use App\Helpers\PortfolioInput;
use App\Helpers\PortfolioResponse;
use App\Services\FamilyService;

$family = new FamilyService($repository, (int) $user['Id']);
$operation = substr($action, strlen('family-'));
$body = in_array($method, ['POST', 'PUT', 'PATCH'], true)
    && !in_array($operation, ['notification-read', 'notification-all'], true) ? PortfolioInput::body() : [];
if ($operation === 'child-location') {
    $location = $family->latestLocation($id);
    PortfolioResponse::send($location === null ? null : ['location' => $location],
        $location === null ? 'No location yet.' : 'Success');
    return;
}
[$data, $message] = match ($operation) {
    'children' => [['children' => $family->children()], 'Success'],
    'child' => [['child' => $family->child($id)], 'Success'],
    'pair-code' => [$family->pairCode($body), 'Pairing code generated.'],
    'pair' => [['child' => $family->pair($body)], 'Child paired successfully.'],
    'child-name' => [['child' => $family->renameChild($id, $body)], 'Success'],
    'child-delete' => [$family->removeChild($id), 'Child removed.'],
    'child-toggle' => [$family->toggle('Children', $id, $body), 'Tracking updated.'],
    'child-history' => [$family->history($id, $_GET), 'Success'],
    'geofences' => [['geofences' => $family->geofences()], 'Success'],
    'geofence-create' => [['geofence' => $family->saveGeofence(null, $body)], 'Geofence created.'],
    'geofence-update' => [['geofence' => $family->saveGeofence($id, $body)], 'Geofence updated.'],
    'geofence-toggle' => [$family->toggle('Geofences', $id, $body), 'Geofence updated.'],
    'geofence-delete' => [$family->deleteGeofence($id), 'Geofence deleted.'],
    'emergency-contacts' => [['contacts' => $family->emergencyContacts()], 'Success'],
    'contact-create' => [['contact' => $family->saveEmergencyContact(null, $body)], 'Contact created.'],
    'contact-update' => [['contact' => $family->saveEmergencyContact($id, $body)], 'Contact updated.'],
    'contact-delete' => [$family->deleteEmergencyContact($id), 'Contact deleted.'],
    'guardians' => [['guardians' => $family->guardians()], 'Success'],
    'guardian-create' => [['guardian' => $family->saveGuardian(null, $body)], 'Guardian invited.'],
    'guardian-update' => [['guardian' => $family->saveGuardian($id, $body)], 'Permissions updated.'],
    'guardian-delete' => [$family->deleteGuardian($id), 'Guardian removed.'],
    'sos-events' => [['events' => $family->sosEvents($_GET)], 'Success'],
    'sos-trigger' => [['event' => $family->triggerSos($id, $body)], 'SOS triggered.'],
    'sos-status' => [['event' => $family->updateSos($id, $body)], 'SOS updated.'],
    'notifications' => [$family->notifications($_GET), 'Success'],
    'notification-read' => [$family->markNotification($id), 'Notification marked read.'],
    'notification-all' => [$family->markNotification(null), 'All notifications marked read.'],
};
PortfolioResponse::send($data, $message);
