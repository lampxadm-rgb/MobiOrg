<?php

namespace App\Service;

use App\Core\Database;
use App\Model\User;
use PDO;

class UserService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function findByUsername(string $username): ?User
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        return $data ? $this->hydrate($data) : null;
    }

    public function findByLogin(string $identifier): ?User
    {
        $stmt = $this->db->prepare("
            SELECT * FROM users 
            WHERE username = ? 
               OR discord_name = ? 
               OR display_name = ? 
               OR discord_nick = ?
        ");
        $stmt->execute([$identifier, $identifier, $identifier, $identifier]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        return $data ? $this->hydrate($data) : null;
    }

    public function findByDiscordId(string $discordId): ?User
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE discord_id = ?");
        $stmt->execute([$discordId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        return $data ? $this->hydrate($data) : null;
    }

    public function findOrCreateFromDiscord(string $discordId, array $userData): ?User
    {
        $user = $this->findByDiscordId($discordId);
        if ($user) {
            return $user;
        }

        if (empty($userData)) {
            return null;
        }

        $name = $userData['name'] ?? null;
        $displayName = $userData['display_name'] ?? null;
        $discordNick = $userData['nick'] ?? null;
        $roles = $userData['roles'] ?? [];
        
        $username = $discordNick ?? $displayName ?? $name;

        if (!$username) {
            return null;
        }

        try {
            $user = new User();
            $user->username = (string)$username;
            $user->discord_name = (string)$name;
            $user->display_name = $displayName;
            $user->discord_nick = $discordNick;
            $user->discord_id = $discordId;
            $user->discord_roles = json_encode($roles);
            $user->locked = false;
            
            if ($this->save($user)) {
                return $user;
            }
        } catch (\Exception $e) {
            // Fallback in case of race condition
            return $this->findByDiscordId($discordId);
        }

        return null;
    }

    public function find(int $id): ?User
    {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);

        return $data ? $this->hydrate($data) : null;
    }

    public function findAll(): array
    {
        $stmt = $this->db->query("SELECT * FROM users ORDER BY username ASC");
        $users = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $users[] = $this->hydrate($row);
        }
        return $users;
    }

    public function save(User $user): bool
    {
        if ($user->id) {
            // Update
            $stmt = $this->db->prepare("
                UPDATE users 
                SET username = ?, password = ?, discord_name = ?, display_name = ?, discord_nick = ?, discord_roles = ?, locked = ?, sc_handle = ?, last_date = NOW() 
                WHERE id = ?
            ");
            return $stmt->execute([
                $user->username, 
                $user->password,
                $user->discord_name,
                $user->display_name,
                $user->discord_nick,
                $user->discord_roles,
                $user->locked ? 1 : 0, 
                $user->sc_handle,
                $user->id
            ]);
        } else {
            // Insert
            $stmt = $this->db->prepare("
                INSERT INTO users (username, password, discord_id, discord_name, display_name, discord_nick, discord_roles, locked, init_date, last_date) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                RETURNING id
            ");
            $res = $stmt->execute([
                $user->username,
                $user->password,
                $user->discord_id, 
                $user->discord_name, 
                $user->display_name, 
                $user->discord_nick, 
                $user->discord_roles,
                $user->locked ? 1 : 0
            ]);
            
            if ($res) {
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row && isset($row['id'])) {
                    $user->id = (int)$row['id'];
                }
            }
            return $res;
        }
    }

    public function updateTheme(User $user, string $mode): bool
    {
        $validModes = ['light', 'dark', 'auto'];
        if (!in_array($mode, $validModes)) {
            return false;
        }
        
        $stmt = $this->db->prepare("UPDATE users SET theme_mode = ? WHERE id = ?");
        if ($stmt->execute([$mode, $user->id])) {
            $user->theme_mode = $mode;
            return true;
        }
        return false;
    }

    /**
     * Update only the Star Citizen handle for a user.
     * Pass null to clear the handle.
     */
    public function updateScHandle(int $userId, ?string $handle): bool
    {
        // Validate: alphanumeric + underscore, max 64 chars (SC handle format)
        if ($handle !== null) {
            $handle = trim($handle);
            if ($handle === '') {
                $handle = null;
            } elseif (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $handle)) {
                return false;
            }
        }

        $stmt = $this->db->prepare("UPDATE users SET sc_handle = ? WHERE id = ?");
        return $stmt->execute([$handle, $userId]);
    }

    private function hydrate(array $data): User
    {
        $user = new User();
        $user->id = (int)$data['id'];
        $user->username = $data['username'];
        $user->password = $data['password'];
        $user->discord_id = (string)$data['discord_id'];
        $user->discord_name = $data['discord_name'];
        $user->display_name = $data['display_name'];
        $user->discord_nick = $data['discord_nick'];
        $user->discord_roles = $data['discord_roles'] ?? '[]';
        $user->locked = (bool)$data['locked'];
        $user->theme_mode = $data['theme_mode'] ?? 'auto';
        $user->sc_handle = $data['sc_handle'] ?? null;
        $user->init_date = $data['init_date'];
        $user->last_date = $data['last_date'];
        return $user;
    }
}
