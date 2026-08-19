<?php

namespace App\Model;

use App\Core\Database;
use PDO;

class User
{
    public ?int $id = null;
    public string $username;              // Corrisponde a username nel DB
    public ?string $password = null;      // Corrisponde a password nel DB
    public string $discord_id;
    public string $discord_name;
    public ?string $display_name = null;
    public ?string $discord_nick = null;
    public string $discord_roles = '[]';  // Stringa JSON o CSV come da DB vecchio
    public bool $locked = false;
    public string $theme_mode = 'auto';   // User theme preference
    public ?string $sc_handle = null;      // Star Citizen in-game handle
    public ?string $init_date = null;
    public ?string $last_date = null;

    /**
     * Get the value of id
     */ 
    public function getId()
    {
        return $this->id;
    }

    /**
     * @deprecated Use UserService::findByUsername instead.
     */
    public static function findByUsername(string $username): ?self
    {
        return (new \App\Service\UserService())->findByUsername($username);
    }

    /**
     * @deprecated Use UserService::findByLogin instead.
     */
    public static function findByLogin(string $identifier): ?self
    {
        return (new \App\Service\UserService())->findByLogin($identifier);
    }

    /**
     * @deprecated Use UserService::findByDiscordId instead.
     */
    public static function findByDiscordId(string $discordId): ?self
    {
        return (new \App\Service\UserService())->findByDiscordId($discordId);
    }

    /**
     * Find user by Discord ID or create a new one with provided data.
     * @deprecated Use UserService::findOrCreateFromDiscord instead.
     */
    public static function findOrCreateFromDiscord(string $discordId, array $userData): ?self
    {
        return (new \App\Service\UserService())->findOrCreateFromDiscord($discordId, $userData);
    }

    /**
     * @deprecated Use UserService::find instead.
     */
    public static function find(int $id): ?self
    {
        return (new \App\Service\UserService())->find($id);
    }

    // Save (Insert or Update)
    
    /**
     * @deprecated Use UserService::findAll instead.
     */
    public static function findAll(): array
    {
        return (new \App\Service\UserService())->findAll();
    }

    /**
     * @deprecated Use UserService::save instead.
     */
    public function save(): bool
    {
        return (new \App\Service\UserService())->save($this);
    }


    /**
     * @deprecated Use UserService::updateTheme instead.
     */
    public function updateTheme(string $mode): bool
    {
        return (new \App\Service\UserService())->updateTheme($this, $mode);
    }

    // Helper per gestire ruoli se sono salvati come JSON stringa
    public function getRolesArray(): array 
    {
        return json_decode($this->discord_roles, true) ?: [];
    }
}
