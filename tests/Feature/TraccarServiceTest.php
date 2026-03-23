<?php

use App\Services\TraccarService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Config::set('services.traccar', [
        'url'      => 'https://demo.traccar.org/api',
        'username' => 'test_user',
        'password' => 'test_password',
    ]);
    $this->service = new TraccarService();
});

// ---------------------------------------------------------------------------
// Devices
// ---------------------------------------------------------------------------

test('it can fetch devices', function () {
    Http::fake([
        '*/devices*' => Http::response([
            ['id' => 1, 'name' => 'Device 1'],
        ], 200),
    ]);

    $devices = $this->service->devices();

    expect($devices)->toBeCollection()->toHaveCount(1);
});

test('it can save a device (create)', function () {
    Http::fake([
        '*/devices' => Http::response(['id' => 1, 'name' => 'New Device', 'uniqueId' => 'abc123'], 200),
    ]);

    $device = $this->service->saveDevice(['name' => 'New Device', 'uniqueId' => 'abc123']);

    expect($device['id'])->toBe(1);
    Http::assertSent(fn($r) => $r->method() === 'POST');
});

test('it can update a device', function () {
    Http::fake([
        '*/devices/1' => Http::response(['id' => 1, 'name' => 'Updated'], 200),
    ]);

    $device = $this->service->saveDevice(['id' => 1, 'name' => 'Updated', 'uniqueId' => 'abc123']);

    expect($device['name'])->toBe('Updated');
    Http::assertSent(fn($r) => $r->method() === 'PUT');
});

test('it can delete a device', function () {
    Http::fake([
        '*/devices/1' => Http::response(null, 204),
    ]);

    $result = $this->service->deleteDevice(1);

    expect($result)->toBeTrue();
    Http::assertSent(fn($r) => $r->method() === 'DELETE');
});

// ---------------------------------------------------------------------------
// Server
// ---------------------------------------------------------------------------

test('it can fetch server info', function () {
    Http::fake([
        '*/server' => Http::response(['version' => '6.0'], 200),
    ]);

    $server = $this->service->server();

    expect($server['version'])->toBe('6.0');
});

test('it can geocode coordinates', function () {
    Http::fake([
        '*/server/geocode*' => Http::response('123 Main St', 200),
    ]);

    $address = $this->service->geocode(40.7128, -74.0060);

    expect($address)->toBe('123 Main St');
});

test('it can check server health', function () {
    Http::fake([
        '*/health' => Http::response('OK', 200),
    ]);

    $status = $this->service->health();

    expect($status)->toBe('OK');
});

// ---------------------------------------------------------------------------
// Session
// ---------------------------------------------------------------------------

test('it can generate a session token', function () {
    Http::fake([
        '*/session/token' => Http::response('token123', 200),
    ]);

    $token = $this->service->generateToken('2024-01-01T00:00:00Z');

    expect($token)->toBe('token123');
    Http::assertSent(fn($r) => $r->method() === 'POST');
});

test('it can revoke a session token', function () {
    Http::fake([
        '*/session/token/revoke' => Http::response(null, 204),
    ]);

    // Should not throw
    $this->service->revokeToken('token123');

    Http::assertSent(fn($r) => $r->method() === 'POST' && str_contains($r->url(), 'token/revoke'));
});

test('it can login', function () {
    Http::fake([
        '*/session' => Http::response(['id' => 1, 'name' => 'Test User', 'email' => 'test@example.com'], 200),
    ]);

    $user = $this->service->login('test@example.com', 'password');

    expect($user['email'])->toBe('test@example.com');
    Http::assertSent(fn($r) => $r->method() === 'POST');
});

test('it can logout', function () {
    Http::fake([
        '*/session' => Http::response(null, 204),
    ]);

    // Should not throw
    $this->service->logout();

    Http::assertSent(fn($r) => $r->method() === 'DELETE');
});

// ---------------------------------------------------------------------------
// Positions
// ---------------------------------------------------------------------------

test('it can fetch positions', function () {
    Http::fake([
        '*/positions*' => Http::response([
            ['id' => 1, 'latitude' => 10.5, 'longitude' => 20.5],
        ], 200),
    ]);

    $positions = $this->service->positions(['deviceId' => 1]);

    expect($positions)->toBeCollection()->toHaveCount(1);
});

test('it can export positions as kml', function () {
    Http::fake([
        '*/positions/kml*' => Http::response('<kml/>', 200),
    ]);

    $kml = $this->service->exportPositionsKml(1, '2023-01-01T00:00:00Z', '2023-01-02T00:00:00Z');

    expect($kml)->toContain('<kml');
    Http::assertSent(fn($r) => str_contains($r->url(), '/positions/kml'));
});

test('it can export positions as csv', function () {
    Http::fake([
        // exportPositionsCsv() calls GET /positions/csv — use the specific method
        '*/positions/csv*' => Http::response("id,lat,lon\n1,10.5,20.5", 200),
    ]);

    $csv = $this->service->exportPositionsCsv(1, '2023-01-01T00:00:00Z', '2023-01-02T00:00:00Z');

    expect($csv)->toContain('id,lat,lon');
    Http::assertSent(fn($r) => str_contains($r->url(), '/positions/csv'));
});

test('it can export positions as gpx', function () {
    Http::fake([
        '*/positions/gpx*' => Http::response('<gpx/>', 200),
    ]);

    $gpx = $this->service->exportPositionsGpx(1, '2023-01-01T00:00:00Z', '2023-01-02T00:00:00Z');

    expect($gpx)->toContain('<gpx');
});

test('it can delete positions in a time range', function () {
    Http::fake([
        '*/positions*' => Http::response(null, 204),
    ]);

    // Should not throw
    $this->service->deletePositions([
        'deviceId' => 1,
        'from'     => '2023-01-01T00:00:00Z',
        'to'       => '2023-01-02T00:00:00Z',
    ]);

    Http::assertSent(fn($r) => $r->method() === 'DELETE');
});

test('it can delete a single position', function () {
    Http::fake([
        '*/positions/42' => Http::response(null, 204),
    ]);

    $this->service->deletePosition(42);

    Http::assertSent(fn($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/positions/42'));
});

// ---------------------------------------------------------------------------
// Commands
// ---------------------------------------------------------------------------

test('it can send a command (legacy signature)', function () {
    Http::fake([
        '*/commands/send' => Http::response(['id' => 1, 'type' => 'engineStop'], 200),
    ]);

    $response = $this->service->sendCommand(1, 'engineStop', ['code' => '1234']);

    expect($response->successful())->toBeTrue();
    Http::assertSent(function ($request) {
        return $request->method() === 'POST'
            && $request['deviceId'] === 1
            && $request['type'] === 'engineStop'
            && $request['attributes'] === ['code' => '1234'];
    });
});

test('it can send a command (new signature)', function () {
    Http::fake([
        '*/commands/send' => Http::response(['id' => 1, 'type' => 'engineStop'], 200),
    ]);

    $response = $this->service->sendCommand(['deviceId' => 1, 'type' => 'engineStop']);

    expect($response->successful())->toBeTrue();
    Http::assertSent(function ($request) {
        return $request->method() === 'POST'
            && $request['deviceId'] === 1
            && $request['type'] === 'engineStop';
    });
});

test('it can send a command to a group', function () {
    Http::fake([
        '*/commands/send*' => Http::response([], 202),
    ]);

    $response = $this->service->sendCommand(['type' => 'engineStop'], 5);

    // 202 = queued, still "successful" in HTTP terms
    expect($response->status())->toBe(202);
    Http::assertSent(fn($r) => str_contains($r->url(), 'groupId=5'));
});

test('it can fetch saved commands for a device', function () {
    Http::fake([
        '*/commands/send*' => Http::response([['id' => 1, 'type' => 'engineStop']], 200),
    ]);

    $commands = $this->service->commandsForDevice(1);

    expect($commands)->toBeCollection()->toHaveCount(1);
    Http::assertSent(fn($r) => $r->method() === 'GET' && str_contains($r->url(), 'deviceId=1'));
});

test('it can fetch command types', function () {
    Http::fake([
        '*/commands/types*' => Http::response([['type' => 'engineStop'], ['type' => 'engineResume']], 200),
    ]);

    $types = $this->service->commandTypes(1);

    expect($types)->toBeCollection()->toHaveCount(2);
});

// ---------------------------------------------------------------------------
// Groups
// ---------------------------------------------------------------------------

test('it can fetch groups', function () {
    Http::fake([
        '*/groups*' => Http::response([['id' => 1, 'name' => 'Fleet A']], 200),
    ]);

    $groups = $this->service->groups();

    expect($groups)->toBeCollection()->toHaveCount(1);
});

// ---------------------------------------------------------------------------
// Users
// ---------------------------------------------------------------------------

test('it can fetch users', function () {
    Http::fake([
        '*/users*' => Http::response([['id' => 1, 'name' => 'Alice', 'email' => 'alice@example.com']], 200),
    ]);

    $users = $this->service->users();

    expect($users)->toBeCollection()->toHaveCount(1);
});

// ---------------------------------------------------------------------------
// Permissions
// ---------------------------------------------------------------------------

test('it can link objects (permissions)', function () {
    Http::fake([
        '*/permissions' => Http::response(null, 204),
    ]);

    $result = $this->service->link(['userId' => 1, 'deviceId' => 1]);

    expect($result)->toBeTrue();
    Http::assertSent(fn($r) => $r->method() === 'POST');
});

test('it can unlink objects (permissions)', function () {
    Http::fake([
        '*/permissions' => Http::response(null, 204),
    ]);

    $result = $this->service->unlink(['userId' => 1, 'deviceId' => 1]);

    expect($result)->toBeTrue();
    Http::assertSent(fn($r) => $r->method() === 'DELETE');
});

// ---------------------------------------------------------------------------
// Notifications
// ---------------------------------------------------------------------------

test('it can send a custom notification', function () {
    Http::fake([
        '*/notifications/send/mail*' => Http::response(null, 204),
    ]);

    $this->service->sendCustomNotification('mail', ['subject' => 'Test'], [1, 2]);

    Http::assertSent(function ($request) {
        // Laravel encodes array query params as userId%5B0%5D=1&userId%5B1%5D=2
        return str_contains($request->url(), 'notifications/send/mail')
            && str_contains($request->url(), 'userId');
    });
});

test('it can fetch notification types', function () {
    Http::fake([
        '*/notifications/types' => Http::response([['type' => 'deviceOnline']], 200),
    ]);

    $types = $this->service->notificationTypes();

    expect($types)->toBeCollection()->toHaveCount(1);
});

// ---------------------------------------------------------------------------
// Statistics
// ---------------------------------------------------------------------------

test('it can fetch statistics', function () {
    Http::fake([
        '*/statistics*' => Http::response([['captureTime' => '2023-01-01T00:00:00Z']], 200),
    ]);

    // statistics() requires both from and to — not an optional array
    $stats = $this->service->statistics('2023-01-01T00:00:00Z', '2023-01-02T00:00:00Z');

    expect($stats)->toBeCollection()->toHaveCount(1);
    Http::assertSent(fn($r) => str_contains($r->url(), 'from=') && str_contains($r->url(), 'to='));
});

// ---------------------------------------------------------------------------
// Geofences
// ---------------------------------------------------------------------------

test('it can fetch geofences', function () {
    Http::fake([
        '*/geofences*' => Http::response([['id' => 1, 'name' => 'Zone A']], 200),
    ]);

    $geofences = $this->service->geofences();

    expect($geofences)->toBeCollection()->toHaveCount(1);
});

// ---------------------------------------------------------------------------
// Events
// ---------------------------------------------------------------------------

test('it can fetch a single event', function () {
    Http::fake([
        '*/events/99' => Http::response(['id' => 99, 'type' => 'deviceOnline'], 200),
    ]);

    $event = $this->service->event(99);

    expect($event['id'])->toBe(99);
    Http::assertSent(fn($r) => $r->method() === 'GET' && str_contains($r->url(), '/events/99'));
});

// ---------------------------------------------------------------------------
// Reports
// ---------------------------------------------------------------------------

test('it can fetch a route report', function () {
    Http::fake([
        '*/reports/route*' => Http::response([['id' => 1, 'latitude' => 10.5]], 200),
    ]);

    $route = $this->service->reportRoute([
        'deviceId' => [1],
        'from'     => '2023-01-01T00:00:00Z',
        'to'       => '2023-01-02T00:00:00Z',
    ]);

    expect($route)->toBeCollection()->toHaveCount(1);
});

// ---------------------------------------------------------------------------
// Error handling
// ---------------------------------------------------------------------------

test('it throws exception on http failure', function () {
    Http::fake([
        '*/devices*' => Http::response(['error' => 'Unauthorized'], 401),
    ]);

    expect(fn() => $this->service->devices())->toThrow(\Illuminate\Http\Client\RequestException::class);
});