<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Traccar GPS Tracking Server API Service
 *
 * Full implementation of the Traccar REST API (v6.12.2).
 *
 * Configuration (config/services.php):
 *
 *   'traccar' => [
 *       'url'      => env('TRACCAR_URL', 'http://localhost:8082/api'),
 *       'username' => env('TRACCAR_USERNAME'),
 *       'password' => env('TRACCAR_PASSWORD'),
 *       'token'    => env('TRACCAR_TOKEN'),
 *   ],
 *
 * Authentication priority: token > basic auth.
 *
 * @see https://www.traccar.org/api-reference/
 */
class TraccarService
{
    private string $baseUrl;
    private ?string $username;
    private ?string $password;
    private ?string $token;

    public function __construct()
    {
        $config = config('services.traccar');

        $this->baseUrl  = rtrim($config['url'] ?? 'http://localhost:8082/api', '/');
        $this->username = $config['username'] ?? null;
        $this->password = $config['password'] ?? null;
        $this->token    = $config['token'] ?? null;
    }

    // -------------------------------------------------------------------------
    // Foundation
    // -------------------------------------------------------------------------

    /**
     * Build an authenticated HTTP request.
     */
    protected function request(): PendingRequest
    {
        $request = Http::baseUrl($this->baseUrl)->acceptJson();

        if ($this->token) {
            $request = $request->withToken($this->token);
        } elseif ($this->username && $this->password) {
            $request = $request->withBasicAuth($this->username, $this->password);
        }

        return $request;
    }

    // =========================================================================
    // HEALTH
    // =========================================================================

    /**
     * Check server health (no auth required).
     * Returns plain-text "OK" when healthy.
     */
    public function health(): string
    {
        return $this->request()->get('/health')->throw()->body();
    }

    // =========================================================================
    // SERVER
    // =========================================================================

    /**
     * Fetch server information (no auth required).
     */
    public function server(): array
    {
        return $this->request()->get('/server')->throw()->json();
    }

    /**
     * Update server configuration.
     */
    public function saveServer(array $data): array
    {
        return $this->request()->put('/server', $data)->throw()->json();
    }

    /**
     * Reverse-geocode a coordinate pair.
     * Returns a plain-text address string.
     */
    public function geocode(float $latitude, float $longitude): string
    {
        return $this->request()
            ->get('/server/geocode', compact('latitude', 'longitude'))
            ->throw()
            ->body();
    }

    /**
     * Fetch the list of available IANA timezone identifiers.
     */
    public function timezones(): Collection
    {
        return $this->request()->get('/server/timezones')->throw()->collect();
    }

    /**
     * Upload a server-side file (e.g. logo, map tiles).
     * $path is the server-relative path (e.g. "logo.png").
     */
    public function uploadServerFile(string $path, string $content): void
    {
        $this->request()
            ->withBody($content, 'application/octet-stream')
            ->post("/server/file/{$path}")
            ->throw();
    }

    /**
     * Trigger JVM garbage collection on the server.
     */
    public function gc(): void
    {
        $this->request()->get('/server/gc')->throw();
    }

    /**
     * Fetch cache diagnostics as a plain-text report.
     */
    public function cache(): string
    {
        return $this->request()->get('/server/cache')->throw()->body();
    }

    /**
     * Reboot the Traccar server process.
     */
    public function reboot(): void
    {
        $this->request()->post('/server/reboot')->throw();
    }

    // =========================================================================
    // SESSION
    // =========================================================================

    /**
     * Fetch the current session / user info.
     * Pass a share $token to authenticate via a shared device token.
     */
    public function session(?string $token = null): array
    {
        $params = $token ? ['token' => $token] : [];

        return $this->request()->get('/session', $params)->throw()->json();
    }

    /**
     * Create a new session (login).
     * Returns the authenticated User object.
     */
    public function login(string $email, string $password): array
    {
        return $this->request()
            ->asForm()
            ->post('/session', compact('email', 'password'))
            ->throw()
            ->json();
    }

    /**
     * Destroy the current session (logout).
     */
    public function logout(): void
    {
        $this->request()->delete('/session')->throw();
    }

    /**
     * Generate a new session token.
     * $expiration should be an ISO 8601 datetime string or null for no expiry.
     */
    public function generateToken(?string $expiration = null): string
    {
        $payload = $expiration ? ['expiration' => $expiration] : [];

        return $this->request()
            ->asForm()
            ->post('/session/token', $payload)
            ->throw()
            ->body();
    }

    /**
     * Revoke a previously issued session token.
     */
    public function revokeToken(string $token): void
    {
        $this->request()
            ->asForm()
            ->post('/session/token/revoke', compact('token'))
            ->throw();
    }

    /**
     * Initiate an OpenID Connect authentication flow.
     * Redirects (HTTP 303) to the configured identity provider.
     * Typically used by opening this URL in a browser, not via HTTP client.
     *
     * Returns the redirect Response so the caller can extract the Location header.
     */
    public function openIdAuth(): Response
    {
        return $this->request()->get('/session/openid/auth')->throw();
    }

    /**
     * Handle the OpenID Connect callback after successful authentication.
     * The identity provider redirects here; Traccar then redirects (HTTP 303)
     * to the application homepage with a session established.
     *
     * Returns the redirect Response so the caller can extract the Location header.
     */
    public function openIdCallback(): Response
    {
        return $this->request()->get('/session/openid/callback')->throw();
    }

    // =========================================================================
    // STATISTICS
    // =========================================================================

    /**
     * Fetch server statistics for a time range.
     * Both $from and $to are required ISO 8601 datetime strings.
     */
    public function statistics(string $from, string $to): Collection
    {
        return $this->request()
            ->get('/statistics', compact('from', 'to'))
            ->throw()
            ->collect();
    }

    // =========================================================================
    // DEVICES
    // =========================================================================

    /**
     * Fetch a list of devices.
     *
     * Useful params:
     *   all (bool)         – admins/managers only: return all devices
     *   userId (int)       – filter by user
     *   id (int|int[])     – fetch specific device(s); repeatable
     *   uniqueId (string)  – fetch by uniqueId; repeatable
     *   excludeAttributes  – omit attributes map from payload
     *   limit / offset     – pagination
     *   keyword (string)   – search name, uniqueId, phone, model, contact
     */
    public function devices(array $params = []): Collection
    {
        return $this->request()->get('/devices', $params)->throw()->collect();
    }

    /**
     * Create or update a device.
     * If $data contains 'id', a PUT is issued; otherwise POST.
     */
    public function saveDevice(array $data): array
    {
        return $this->saveEntity('devices', $data);
    }

    /**
     * Delete a device by its ID.
     */
    public function deleteDevice(int $id): bool
    {
        return $this->deleteEntity('devices', $id);
    }

    /**
     * Update the totalDistance and hours accumulators for a device.
     */
    public function updateAccumulators(int $id, array $data): void
    {
        $this->request()->put("/devices/{$id}/accumulators", $data)->throw();
    }

    /**
     * Upload or replace the image for a device.
     * Sends raw binary content with an image/* content type.
     * Returns the stored filename.
     */
    public function uploadDeviceImage(int $id, string $filePath): string
    {
        $mime = mime_content_type($filePath) ?: 'image/jpeg';

        return $this->request()
            ->withBody(file_get_contents($filePath), $mime)
            ->post("/devices/{$id}/image")
            ->throw()
            ->body();
    }

    /**
     * Create a temporary share link for a device.
     * $expiration is an ISO 8601 datetime string.
     * Returns a signed JWT token string.
     */
    public function shareDevice(int $deviceId, string $expiration): string
    {
        return $this->request()
            ->asForm()
            ->post('/devices/share', compact('deviceId', 'expiration'))
            ->throw()
            ->body();
    }

    // =========================================================================
    // POSITIONS
    // =========================================================================

    /**
     * Fetch positions.
     *
     * Without params returns the latest known position for all user devices.
     * With deviceId + from + to (ISO 8601) returns a history range.
     * With id (int or array of ints) returns specific position records.
     *
     * NOTE: Traccar strongly recommends using the WebSocket API for live
     * position updates rather than polling this endpoint.
     */
    public function positions(array $params = []): Collection
    {
        return $this->request()->get('/positions', $params)->throw()->collect();
    }

    /**
     * Delete all positions for a device within a time span.
     * Requires deviceId, from, and to (ISO 8601).
     */
    public function deletePositions(array $params): void
    {
        $this->request()->delete('/positions', $params)->throw();
    }

    /**
     * Delete a single position by ID.
     */
    public function deletePosition(int $id): void
    {
        $this->request()->delete("/positions/{$id}")->throw();
    }

    /**
     * Export positions in KML format.
     * Requires deviceId, from, and to (ISO 8601). Returns raw KML string.
     */
    public function exportPositionsKml(int $deviceId, string $from, string $to): string
    {
        return $this->request()
            ->get('/positions/kml', compact('deviceId', 'from', 'to'))
            ->throw()
            ->body();
    }

    /**
     * Export positions in CSV format.
     * Requires deviceId, from, and to. Optionally accepts geofenceId.
     */
    public function exportPositionsCsv(int $deviceId, string $from, string $to, ?int $geofenceId = null): string
    {
        $params = array_filter(compact('deviceId', 'from', 'to', 'geofenceId'), fn($v) => $v !== null);

        return $this->request()
            ->get('/positions/csv', $params)
            ->throw()
            ->body();
    }

    /**
     * Export positions in GPX format.
     * Requires deviceId, from, and to.
     */
    public function exportPositionsGpx(int $deviceId, string $from, string $to): string
    {
        return $this->request()
            ->get('/positions/gpx', compact('deviceId', 'from', 'to'))
            ->throw()
            ->body();
    }

    /**
     * Export positions in the given format.
     *
     * @deprecated Use exportPositionsKml(), exportPositionsCsv(), or exportPositionsGpx() instead.
     *
     * @param  string  $format  One of: "kml", "csv", "gpx"
     * @param  array   $params  Must include deviceId, from, to (ISO 8601). CSV also accepts geofenceId.
     */
    public function exportPositions(string $format, array $params): string
    {
        return $this->request()
            ->get("/positions/{$format}", $params)
            ->throw()
            ->body();
    }

    // =========================================================================
    // EVENTS
    // =========================================================================

    /**
     * Fetch a list of events.
     *
     * NOTE: The official Traccar OpenAPI spec (v6.12.2) does not define a bare
     * GET /events list endpoint. Use reportEvents() for time-range event reports.
     * This method is retained for compatibility with older server versions that
     * may expose this endpoint informally.
     *
     * Common params: deviceId, groupId, type, from, to.
     */
    public function events(array $params = []): Collection
    {
        return $this->request()->get('/events', $params)->throw()->collect();
    }

    /**
     * Fetch a single event by ID.
     */
    public function event(int $id): array
    {
        return $this->request()->get("/events/{$id}")->throw()->json();
    }

    // =========================================================================
    // GROUPS
    // =========================================================================

    /**
     * Fetch groups.
     * Supports: all, userId, limit, offset, keyword.
     */
    public function groups(array $params = []): Collection
    {
        return $this->request()->get('/groups', $params)->throw()->collect();
    }

    /**
     * Create or update a group.
     */
    public function saveGroup(array $data): array
    {
        return $this->saveEntity('groups', $data);
    }

    /**
     * Delete a group by ID.
     */
    public function deleteGroup(int $id): bool
    {
        return $this->deleteEntity('groups', $id);
    }

    // =========================================================================
    // USERS
    // =========================================================================

    /**
     * Fetch users.
     * Supports: userId (admin/manager only), limit, offset, keyword.
     */
    public function users(array $params = []): Collection
    {
        return $this->request()->get('/users', $params)->throw()->collect();
    }

    /**
     * Create or update a user.
     */
    public function saveUser(array $data): array
    {
        return $this->saveEntity('users', $data);
    }

    /**
     * Delete a user by ID.
     */
    public function deleteUser(int $id): bool
    {
        return $this->deleteEntity('users', $id);
    }

    /**
     * Generate a TOTP (time-based one-time password) secret for the current user.
     * No authentication is required for this endpoint.
     */
    public function generateTotp(): string
    {
        return $this->request()->post('/users/totp')->throw()->body();
    }

    // =========================================================================
    // GEOFENCES
    // =========================================================================

    /**
     * Fetch geofences.
     * Supports: all, userId, deviceId, groupId, refresh, limit, offset, keyword.
     */
    public function geofences(array $params = []): Collection
    {
        return $this->request()->get('/geofences', $params)->throw()->collect();
    }

    /**
     * Create or update a geofence.
     */
    public function saveGeofence(array $data): array
    {
        return $this->saveEntity('geofences', $data);
    }

    /**
     * Delete a geofence by ID.
     */
    public function deleteGeofence(int $id): bool
    {
        return $this->deleteEntity('geofences', $id);
    }

    // =========================================================================
    // DRIVERS
    // =========================================================================

    /**
     * Fetch drivers.
     * Supports: all, userId, deviceId, groupId, refresh, limit, offset, keyword.
     */
    public function drivers(array $params = []): Collection
    {
        return $this->request()->get('/drivers', $params)->throw()->collect();
    }

    /**
     * Create or update a driver.
     */
    public function saveDriver(array $data): array
    {
        return $this->saveEntity('drivers', $data);
    }

    /**
     * Delete a driver by ID.
     */
    public function deleteDriver(int $id): bool
    {
        return $this->deleteEntity('drivers', $id);
    }

    // =========================================================================
    // MAINTENANCE
    // =========================================================================

    /**
     * Fetch maintenance records.
     * Supports: all, userId, deviceId, groupId, refresh, limit, offset, keyword.
     */
    public function maintenance(array $params = []): Collection
    {
        return $this->request()->get('/maintenance', $params)->throw()->collect();
    }

    /**
     * Create or update a maintenance record.
     */
    public function saveMaintenance(array $data): array
    {
        return $this->saveEntity('maintenance', $data);
    }

    /**
     * Delete a maintenance record by ID.
     */
    public function deleteMaintenance(int $id): bool
    {
        return $this->deleteEntity('maintenance', $id);
    }

    // =========================================================================
    // CALENDARS
    // =========================================================================

    /**
     * Fetch calendars.
     * Supports: all, userId, limit, offset, keyword.
     */
    public function calendars(array $params = []): Collection
    {
        return $this->request()->get('/calendars', $params)->throw()->collect();
    }

    /**
     * Create or update a calendar.
     */
    public function saveCalendar(array $data): array
    {
        return $this->saveEntity('calendars', $data);
    }

    /**
     * Delete a calendar by ID.
     */
    public function deleteCalendar(int $id): bool
    {
        return $this->deleteEntity('calendars', $id);
    }

    // =========================================================================
    // COMPUTED ATTRIBUTES
    // =========================================================================

    /**
     * Fetch computed attributes.
     * Supports: all, userId, deviceId, groupId, refresh, limit, offset, keyword.
     */
    public function attributes(array $params = []): Collection
    {
        return $this->request()->get('/attributes/computed', $params)->throw()->collect();
    }

    /**
     * Create or update a computed attribute.
     */
    public function saveAttribute(array $data): array
    {
        return $this->saveEntity('attributes/computed', $data);
    }

    /**
     * Delete a computed attribute by ID.
     */
    public function deleteAttribute(int $id): bool
    {
        return $this->deleteEntity('attributes/computed', $id);
    }

    // =========================================================================
    // NOTIFICATIONS
    // =========================================================================

    /**
     * Fetch notifications.
     * Supports: all, userId, deviceId, groupId, refresh, limit, offset, keyword.
     */
    public function notifications(array $params = []): Collection
    {
        return $this->request()->get('/notifications', $params)->throw()->collect();
    }

    /**
     * Create or update a notification.
     */
    public function saveNotification(array $data): array
    {
        return $this->saveEntity('notifications', $data);
    }

    /**
     * Delete a notification by ID.
     */
    public function deleteNotification(int $id): bool
    {
        return $this->deleteEntity('notifications', $id);
    }

    /**
     * Fetch the list of available notification types.
     */
    public function notificationTypes(): Collection
    {
        return $this->request()->get('/notifications/types')->throw()->collect();
    }

    /**
     * Send a test notification to the current user via Email and SMS.
     */
    public function testNotification(): void
    {
        $this->request()->post('/notifications/test')->throw();
    }

    /**
     * Send a custom notification to selected users via a named notificator.
     *
     * @param  string  $notificator  e.g. "mail", "sms", "firebase"
     * @param  array   $data         NotificationMessage payload
     * @param  int[]   $userIds      Optional list of target user IDs; empty = all permitted users
     */
    public function sendCustomNotification(string $notificator, array $data, array $userIds = []): void
    {
        $query = $userIds ? ['userId' => $userIds] : [];

        $this->request()
            ->withQueryParameters($query)
            ->post("/notifications/send/{$notificator}", $data)
            ->throw();
    }

    // =========================================================================
    // ORDERS
    // =========================================================================

    /**
     * Fetch orders.
     * Supports: all, userId, excludeAttributes, limit, offset, keyword.
     */
    public function orders(array $params = []): Collection
    {
        return $this->request()->get('/orders', $params)->throw()->collect();
    }

    /**
     * Create or update an order.
     */
    public function saveOrder(array $data): array
    {
        return $this->saveEntity('orders', $data);
    }

    /**
     * Delete an order by ID.
     */
    public function deleteOrder(int $id): bool
    {
        return $this->deleteEntity('orders', $id);
    }

    // =========================================================================
    // REPORTS
    // =========================================================================

    /**
     * Fetch a route report (list of Positions) for devices/groups over a time range.
     * At least one deviceId or groupId is required. from/to are ISO 8601.
     */
    public function reportRoute(array $params): Collection
    {
        return $this->request()->get('/reports/route', $params)->throw()->collect();
    }

    /**
     * Fetch an events report for devices/groups over a time range.
     * Supports an optional 'type' array (use '%' to return all event types).
     */
    public function reportEvents(array $params): Collection
    {
        return $this->request()->get('/reports/events', $params)->throw()->collect();
    }

    /**
     * Fetch geofence enter/exit intervals for devices/groups over a time range.
     * Optionally filter by geofenceId array.
     */
    public function reportGeofences(array $params): Collection
    {
        return $this->request()->get('/reports/geofences', $params)->throw()->collect();
    }

    /**
     * Fetch a summary report (distance, hours, etc.) for devices/groups.
     */
    public function reportSummary(array $params): Collection
    {
        return $this->request()->get('/reports/summary', $params)->throw()->collect();
    }

    /**
     * Fetch a trips report for devices/groups.
     */
    public function reportTrips(array $params): Collection
    {
        return $this->request()->get('/reports/trips', $params)->throw()->collect();
    }

    /**
     * Fetch a stops report for devices/groups.
     */
    public function reportStops(array $params): Collection
    {
        return $this->request()->get('/reports/stops', $params)->throw()->collect();
    }

    /**
     * Generic report fetcher for custom/extended report types.
     *
     * @param  string  $type  e.g. "route", "events", "trips", "stops", "summary"
     */
    public function reports(string $type, array $params = []): Collection
    {
        return $this->request()->get("/reports/{$type}", $params)->throw()->collect();
    }

    // =========================================================================
    // COMMANDS
    // =========================================================================

    /**
     * Fetch saved commands.
     * Supports: all, userId, deviceId, groupId, refresh, limit, offset, keyword.
     */
    public function commands(array $params = []): Collection
    {
        return $this->request()->get('/commands', $params)->throw()->collect();
    }

    /**
     * Create or update a saved command.
     */
    public function saveCommand(array $data): array
    {
        return $this->saveEntity('commands', $data);
    }

    /**
     * Delete a saved command by ID.
     */
    public function deleteCommand(int $id): bool
    {
        return $this->deleteEntity('commands', $id);
    }

    /**
     * Fetch the saved commands that are currently supported by a device
     * (filtered by device protocol).
     */
    public function commandsForDevice(int $deviceId): Collection
    {
        return $this->request()
            ->get('/commands/send', ['deviceId' => $deviceId])
            ->throw()
            ->collect();
    }

    /**
     * Dispatch a command to a device (or all devices in a group).
     *
     * Two calling conventions are supported:
     *
     *   New (preferred):
     *     sendCommand(['deviceId' => 1, 'type' => 'engineStop', 'attributes' => []])
     *     sendCommand(['deviceId' => 1, 'type' => 'engineStop'], groupId: 5)
     *
     *   Legacy (backward-compatible):
     *     sendCommand(int $deviceId, string $type, array $attributes = [])
     *
     * Returns the full HTTP Response so callers can inspect whether the command
     * was sent immediately (HTTP 200) or queued (HTTP 202).
     *
     * @param  array|int        $dataOrDeviceId  Command payload array, or legacy device ID integer
     * @param  string|int|null  $typeOrGroupId   Legacy command type string, or new-style optional groupId
     * @param  array            $attributes      Legacy attributes array (only used in legacy mode)
     */
    public function sendCommand(array|int $dataOrDeviceId, string|int|null $typeOrGroupId = null, array $attributes = []): Response
    {
        // Legacy signature: sendCommand(int $deviceId, string $type, array $attributes)
        if (is_int($dataOrDeviceId)) {
            $data  = ['deviceId' => $dataOrDeviceId, 'type' => $typeOrGroupId, 'attributes' => $attributes];
            $query = [];
        } else {
            // New signature: sendCommand(array $data, ?int $groupId)
            $data  = $dataOrDeviceId;
            $query = is_int($typeOrGroupId) && $typeOrGroupId ? ['groupId' => $typeOrGroupId] : [];
        }

        return $this->request()
            ->withQueryParameters($query)
            ->post('/commands/send', $data)
            ->throw();
    }

    /**
     * Fetch the list of available command types for a device.
     *
     * @param  int|null   $deviceId    Omit to get all possible command types
     * @param  bool|null  $textChannel True to return SMS commands; false/null for data commands
     */
    public function commandTypes(?int $deviceId = null, ?bool $textChannel = null): Collection
    {
        $params = array_filter(
            ['deviceId' => $deviceId, 'textChannel' => $textChannel],
            fn($v) => $v !== null
        );

        return $this->request()->get('/commands/types', $params)->throw()->collect();
    }

    // =========================================================================
    // PERMISSIONS
    // =========================================================================

    /**
     * Link two objects together (e.g. link a user to a device).
     * Returns true on HTTP 204.
     */
    public function link(array $data): bool
    {
        return $this->request()->post('/permissions', $data)->throw()->successful();
    }

    /**
     * Unlink two objects.
     * Returns true on HTTP 204.
     */
    public function unlink(array $data): bool
    {
        return $this->request()->delete('/permissions', $data)->throw()->successful();
    }

    // =========================================================================
    // HELPERS
    // =========================================================================

    /**
     * Create (POST) or update (PUT) an entity.
     * Presence of a non-null 'id' key in $data determines the HTTP verb.
     */
    protected function saveEntity(string $endpoint, array $data): array
    {
        $id     = $data['id'] ?? null;
        $method = $id ? 'put' : 'post';
        $url    = $id ? "/{$endpoint}/{$id}" : "/{$endpoint}";

        return $this->request()->$method($url, $data)->throw()->json();
    }

    /**
     * Delete an entity by ID. Returns true on success.
     */
    protected function deleteEntity(string $endpoint, int $id): bool
    {
        return $this->request()->delete("/{$endpoint}/{$id}")->throw()->successful();
    }
}