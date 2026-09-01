<?php

declare(strict_types=1);

namespace App\Service;

/**
 * TradeCollabService — HTTP client for the portal cross-org trading API.
 *
 * Mirrors the EventCollabService pattern: wraps CollabClientService for HTTP
 * transport and org-id resolution. All methods return decoded JSON arrays or
 * null/[] on failure. They never throw — callers check the return value and
 * degrade gracefully.
 *
 * Endpoints (all under /api/registry/collab/trade/* on the portal):
 *   POST   /trade/listings/{org_id}     — push merchant listings
 *   GET    /trade/listings/{org_id}     — browse other orgs' listings
 *   GET    /trade/listing/{listing_id}  — single listing detail
 *   POST   /trade/orders                — create a purchase order
 *   GET    /trade/orders/incoming/{org_id}  — seller's incoming orders
 *   GET    /trade/orders/outgoing/{org_id}  — buyer's outgoing orders
 *   POST   /trade/orders/{order_id}/status  — update order status
 *   GET    /trade/orders/{order_id}     — single order detail
 *   GET    /trade/orders/count/{org_id} — count unnotified incoming orders
 *
 * Uses the same REGISTRY_URL + REGISTRY_API_KEY as CollabClientService.
 * The container's org id is resolved via CollabClientService::getOrgId().
 */
class TradeCollabService
{
    private ?CollabClientService $collabClient = null;
    private ?int $orgId = null;

    /**
     * Lazy-get the CollabClientService (shared transport + org resolution).
     */
    private function client(): CollabClientService
    {
        return $this->collabClient ??= new CollabClientService();
    }

    /**
     * Get this container's portal org id (cached).
     */
    private function orgId(): ?int
    {
        if ($this->orgId !== null) {
            return $this->orgId;
        }
        return $this->orgId = $this->client()->getOrgId();
    }

    /**
     * Get this container's portal org id (for use by controllers).
     */
    public function getOrgIdForHost(): ?int
    {
        return $this->orgId();
    }

    // -------------------------------------------------------------------------
    // Listings (seller pushes, buyer browses)
    // -------------------------------------------------------------------------

    /**
     * Push (replace) this org's merchant trade listings on the portal.
     *
     * @param array $listings [{asset_ref, asset_snapshot: {name, asset_type, reference_id, quantity, quality, auec_price, location_name, notes}}]
     * @return array|null Response ({success, count}) or null on failure
     */
    public function pushListings(array $listings): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/trade/listings/' . $orgId, [
            'listings' => $listings,
        ], 10);
    }

    /**
     * Browse trade listings from other orgs (in this org's discovery list).
     *
     * @return array|null [{listing_id, org, asset_ref, asset_snapshot, updated_at}] or null
     */
    public function getListings(): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->get('/collab/trade/listings/' . $orgId);
    }

    /**
     * Get a single trade listing by id.
     *
     * @return array|null {listing_id, org, asset_ref, asset_snapshot, updated_at} or null
     */
    public function getListing(int $listingId): ?array
    {
        return $this->get('/collab/trade/listing/' . $listingId);
    }

    // -------------------------------------------------------------------------
    // Orders (buyer creates, seller confirms, buyer confirms receipt)
    // -------------------------------------------------------------------------

    /**
     * Create a trade order (purchase request) — multi-item (cart) model.
     *
     * @param array $data items: [{listing_id, quantity, unit_price?}] (all
     *                    items from the SAME seller org — one cart per org),
     *                    pay_with_credits, pay_with_auec, notes,
     *                    buyer_sc_handle (string|null), buyer_local_op_id (string).
     *                    Legacy single-item callers may pass flat
     *                    listing_id + quantity instead of items.
     * @return array|null {order_id} or error body on 4xx, null on failure
     */
    public function createOrder(array $data): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        $data['from_org_id'] = $orgId;
        return $this->post('/collab/trade/orders', $data, 10);
    }

    /**
     * List incoming trade orders (orders where this org is the seller).
     *
     * @param bool $markNotified If true, atomically mark as notified
     * @return array|null {orders: [...]} or null
     */
    public function listIncomingOrders(bool $markNotified = false): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        $path = '/collab/trade/orders/incoming/' . $orgId;
        if ($markNotified) {
            $path .= '?mark_notified=1';
        }
        return $this->get($path);
    }

    /**
     * List outgoing trade orders (orders where this org is the buyer).
     *
     * @return array|null {orders: [...]} or null
     */
    public function listOutgoingOrders(): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->get('/collab/trade/orders/outgoing/' . $orgId);
    }

    /**
     * Update the status of a trade order.
     *
     * @param int         $orderId  The portal order id
     * @param string      $status   New status
     * @param string|null $localOpId Optional local operation id
     * @param string|null $scHandle  Optional seller SC handle (on approve)
     * @param array|null  $items     Optional per-item confirmed quantities (on approve):
     *                               [{id: portal item id, confirmed_quantity: float}]
     * @return array|null {success: true} or error body on 4xx
     */
    public function updateOrderStatus(int $orderId, string $status, ?string $localOpId = null, ?string $scHandle = null, ?array $items = null): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        $body = [
            'org_id' => $orgId,
            'status' => $status,
        ];
        if ($localOpId !== null && $localOpId !== '') {
            $body['local_op_id'] = $localOpId;
        }
        if ($scHandle !== null) {
            $body['sc_handle'] = $scHandle;
        }
        if ($items !== null) {
            $body['items'] = $items;
        }
        return $this->post('/collab/trade/orders/' . $orderId . '/status', $body);
    }

    /**
     * Get a single trade order by id.
     *
     * @return array|null Order detail or null
     */
    public function getOrder(int $orderId): ?array
    {
        return $this->get('/collab/trade/orders/' . $orderId);
    }

    /**
     * Buyer confirms asset receipt on the portal.
     *
     * Calls the portal's confirm-receipt endpoint, which sets
     * buyer_receipt_confirmed=true and determines the final status based on
     * whether the seller has already confirmed aUEC. Returns the new status.
     *
     * @return array|null {success, status} or null on failure
     */
    public function confirmOrderReceipt(int $orderId): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/trade/orders/' . $orderId . '/confirm-receipt', [
            'org_id' => $orgId,
        ]);
    }

    /**
     * Seller confirms aUEC receipt on the portal.
     *
     * Calls the portal's confirm-auec endpoint, which sets
     * seller_auec_confirmed=true and determines the final status based on
     * whether the buyer has already confirmed receipt. Returns the new status.
     *
     * @return array|null {success, status} or null on failure
     */
    public function confirmOrderAuec(int $orderId): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/trade/orders/' . $orderId . '/confirm-auec', [
            'org_id' => $orgId,
        ]);
    }

    /**
     * Count unnotified incoming trade orders for this org.
     *
     * @return int Count (0 on failure)
     */
    public function countIncomingOrders(): int
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return 0;
        }
        $result = $this->get('/collab/trade/orders/count/' . $orgId);
        if ($result === null) {
            return 0;
        }
        return (int)($result['count'] ?? 0);
    }

    // -------------------------------------------------------------------------
    // HTTP transport (mirrors EventCollabService)
    // -------------------------------------------------------------------------

    private function registryUrl(): string
    {
        return rtrim($_ENV['REGISTRY_URL'] ?? '', '/');
    }

    private function apiKey(): string
    {
        return $_ENV['REGISTRY_API_KEY'] ?? '';
    }

    private function get(string $path): ?array
    {
        return $this->request('GET', $path, null, 5);
    }

    private function post(string $path, array $body, int $timeout = 5): ?array
    {
        return $this->request('POST', $path, $body, $timeout);
    }

    /**
     * Perform an HTTP request to the portal registry trading API.
     * Returns the decoded JSON array, or null on failure. Never throws.
     * For 4xx errors, returns the decoded error body so callers can show
     * specific error messages.
     */
    private function request(string $method, string $path, ?array $body, int $timeout): ?array
    {
        $url = $this->registryUrl() . $path;
        if ($url === $path) {
            return null;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }

        $headers = [
            'Accept: application/json',
            'X-REGISTRY-KEY: ' . $this->apiKey(),
        ];

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            $payload = $body !== null ? json_encode($body) : '';
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            $headers[] = 'Content-Type: application/json';
        }

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            if ($httpCode >= 400 && $httpCode < 500 && $response !== false) {
                $decoded = json_decode((string)$response, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
            return null;
        }

        $decoded = json_decode((string)$response, true);
        return is_array($decoded) ? $decoded : null;
    }
}