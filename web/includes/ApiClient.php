<?php

if (basename($_SERVER['SCRIPT_FILENAME']) === basename(__FILE__)) {
    http_response_code(403);
    exit;
}

class ApiClient
{
    private string $apiKey;

    public function __construct(string $apiKey = API_KEY)
    {
        $this->apiKey = $apiKey;
    }

    /**
     * Authenticate a user by handle and password.
     *
     * @return array{success: bool, error?: string, user_id?: int, handle?: string}
     */
    public function authenticate(string $handle, string $password): array
    {
        return $this->post(API_AUTH, [
            'handle'   => $handle,
            'password' => $password,
        ]);
    }

    /**
     * Get all message groups and sub-boards.
     * If a user ID is provided, subs are filtered by that user's access level.
     *
     * @return array{success: bool, groups?: array}
     */
    public function getAreas(?int $userId = null): array
    {
        $url = API_AREAS;
        if ($userId !== null) {
            $url .= '?user_id=' . $userId;
        }
        return $this->get($url);
    }

    /**
     * Get threads for a sub-board.
     *
     * @return array{success: bool, threads?: array, total?: int}
     */
    public function getThreads(string $sub, int $offset = 0, int $limit = THREADS_PER_PAGE): array
    {
        $params = http_build_query([
            'sub'    => $sub,
            'offset' => $offset,
            'limit'  => $limit,
        ]);
        return $this->get(API_THREADS . '?' . $params);
    }

    /**
     * Get messages in a thread (paginated).
     *
     * @return array{success: bool, messages?: array, total?: int}
     */
    public function getThreadMessages(string $sub, int $threadId, int $offset = 0, int $limit = MSGS_PER_PAGE): array
    {
        $params = http_build_query([
            'sub'       => $sub,
            'thread_id' => $threadId,
            'offset'    => $offset,
            'limit'     => $limit,
        ]);
        return $this->get(API_THREAD_MSGS . '?' . $params);
    }

    /**
     * Post a new message or reply.
     *
     * @return array{success: bool, error?: string}
     */
    public function postMessage(string $sub, int $fromUserId, string $subject, string $body, ?int $replyId = null): array
    {
        $payload = [
            'sub'          => $sub,
            'from_user_id' => $fromUserId,
            'subject'      => $subject,
            'body'         => $body,
        ];
        if ($replyId !== null) {
            $payload['reply_id'] = $replyId;
        }
        return $this->post(API_POST, $payload);
    }

    /**
     * Register a new user account.
     */
    public function register(string $handle, string $password, string $email): array
    {
        return $this->post(API_REGISTER, [
            'handle'   => $handle,
            'password' => $password,
            'email'    => $email,
        ]);
    }

    /**
     * Verify a user's email with a token.
     */
    public function verifyToken(string $token): array
    {
        return $this->get(API_VERIFY . '?token=' . urlencode($token));
    }

    /**
     * Get a user's public profile by handle.
     */
    public function getProfile(string $handle): array
    {
        return $this->get(API_PROFILE . '?handle=' . urlencode($handle));
    }

    /**
     * Get current settings for a user.
     */
    public function getSettings(int $userId): array
    {
        return $this->post(API_SETTINGS, [
            'action'  => 'get_settings',
            'user_id' => $userId,
        ]);
    }

    /**
     * Update a user's profile (location, email).
     */
    public function updateProfile(int $userId, string $location, string $email): array
    {
        return $this->post(API_SETTINGS, [
            'action'   => 'update_profile',
            'user_id'  => $userId,
            'location' => $location,
            'email'    => $email,
        ]);
    }

    /**
     * Change a user's password.
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword): array
    {
        return $this->post(API_SETTINGS, [
            'action'           => 'change_password',
            'user_id'          => $userId,
            'current_password' => $currentPassword,
            'new_password'     => $newPassword,
        ]);
    }

    /**
     * Set a user's avatar from a collection.
     */
    public function setAvatar(int $userId, string $collection, int $offset): array
    {
        return $this->post(API_SETTINGS, [
            'action'     => 'set_avatar',
            'user_id'    => $userId,
            'collection' => $collection,
            'offset'     => $offset,
        ]);
    }

    /**
     * Get list of avatar collections.
     */
    public function getAvatarCollections(): array
    {
        return $this->get(API_AVATARS);
    }

    /**
     * Get all avatars in a specific collection.
     */
    public function getAvatarCollection(string $filename): array
    {
        return $this->get(API_AVATARS . '?collection=' . urlencode($filename));
    }

    /**
     * Get who's currently online (BBS nodes).
     */
    public function getWhosOnline(): array
    {
        return $this->get(API_WHOONLINE);
    }

    /**
     * Get inbox messages for a user.
     */
    public function getInbox(int $userId): array
    {
        return $this->post(API_MAIL, [
            'action'  => 'inbox',
            'user_id' => $userId,
        ]);
    }

    /**
     * Read a specific mail message (marks it as read).
     */
    public function readMail(int $userId, int $msgNumber): array
    {
        return $this->post(API_MAIL, [
            'action'     => 'read',
            'user_id'    => $userId,
            'msg_number' => $msgNumber,
        ]);
    }

    /**
     * Send a private mail message.
     */
    public function sendMail(int $fromUserId, string $toHandle, string $subject, string $body): array
    {
        return $this->post(API_MAIL, [
            'action'       => 'send',
            'from_user_id' => $fromUserId,
            'to_handle'    => $toHandle,
            'subject'      => $subject,
            'body'         => $body,
        ]);
    }

    /**
     * Delete a mail message.
     */
    public function deleteMail(int $userId, int $msgNumber): array
    {
        return $this->post(API_MAIL, [
            'action'     => 'delete',
            'user_id'    => $userId,
            'msg_number' => $msgNumber,
        ]);
    }

    /**
     * Get unread mail count for a user.
     */
    public function getUnreadCount(int $userId): array
    {
        return $this->post(API_MAIL, [
            'action'  => 'unread_count',
            'user_id' => $userId,
        ]);
    }

    /**
     * Get a single message body + author for quoting.
     */
    public function getMessageForQuote(string $sub, int $msgNumber): array
    {
        $params = http_build_query([
            'sub'        => $sub,
            'msg_number' => $msgNumber,
        ]);
        return $this->get(API_QUOTE . '?' . $params);
    }

    /**
     * Search messages across all sub-boards.
     */
    public function search(string $query, string $type = 'subject', int $limit = 50): array
    {
        $params = http_build_query([
            'q'     => $query,
            'type'  => $type,
            'limit' => $limit,
        ]);
        return $this->get(API_SEARCH . '?' . $params);
    }

    // ── Internal HTTP methods ──────────────────────────

    private function get(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            return ['success' => false, 'error' => 'Connection failed: ' . $error];
        }

        // Strip invalid UTF-8 bytes (CP437 high bytes from network BBS messages)
        $response = mb_convert_encoding($response, 'UTF-8', 'UTF-8');

        $data = json_decode($response, true);
        if (!is_array($data)) {
            return ['success' => false, 'error' => 'Invalid API response (HTTP ' . $httpCode . ')'];
        }

        return $data;
    }

    private function post(string $url, array $payload): array
    {
        $json = json_encode($payload);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-API-Key: ' . $this->apiKey,
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            return ['success' => false, 'error' => 'Connection failed: ' . $error];
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            return ['success' => false, 'error' => 'Invalid API response (HTTP ' . $httpCode . ')'];
        }

        return $data;
    }
}
