<?php

namespace App\Service;

use App\Core\Database;
use App\Enum\SystemRole;
use PDO;

class EventCategoryService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function getAll(): array
    {
        $stmt = $this->db->query("SELECT * FROM discord_events_category ORDER BY category ASC");
        return $stmt->fetchAll(PDO::FETCH_CLASS, \App\Model\EventCategory::class);
    }

    public function getById(int $id): ?\App\Model\EventCategory
    {
        $stmt = $this->db->prepare("SELECT * FROM discord_events_category WHERE id = ?");
        $stmt->execute([$id]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, \App\Model\EventCategory::class);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Check if a category is configured as a UNIT_ROLE category (personal/unit events).
     *
     * A category is a unit-role category when its `roles` JSON array contains
     * the synthetic `unit_role` sentinel (App\Enum\SystemRole::UNIT_ROLE->value).
     * Such categories represent personal/unit events and are excluded from the
     * CAPTAIN squad/assignment management capability — they remain exclusive to
     * the event creator and administrators.
     *
     * @param int $categoryId
     * @return bool  True if the category has unit_role among its configured roles.
     */
    public function isUnitRoleCategory(int $categoryId): bool
    {
        $category = $this->getById($categoryId);
        if (!$category) {
            return false;
        }
        return in_array(SystemRole::UNIT_ROLE->value, $category->getRolesArray(), true);
    }

    public function isSellGroup(int $ev_id): bool
    {
        $stmt = $this->db->prepare("SELECT sell_group FROM discord_events_category WHERE id = ?");
        $stmt->execute([$ev_id]);
        return (bool) $stmt->fetchColumn();
    }

    public function create(array $data): bool
    {
        $stmt = $this->db->prepare("
            INSERT INTO discord_events_category 
            (category, roles, channel_id, credits, sell_group, percentage, allow_join, allow_maybe, allow_decline, allow_remove, shareable) 
            VALUES (:category, :roles, :channel_id, :credits, :sell_group, :percentage, :allow_join, :allow_maybe, :allow_decline, :allow_remove, :shareable)
        ");
        
        return $stmt->execute([
            ':category' => $data['category'],
            ':roles' => $data['roles'],
            ':channel_id' => $data['channel_id'],
            ':credits' => $data['credits'],
            ':sell_group' => $data['sell_group'],
            ':percentage' => $data['percentage'],
            ':allow_join' => $data['allow_join'] ?? true,
            ':allow_maybe' => $data['allow_maybe'] ?? false,
            ':allow_decline' => $data['allow_decline'] ?? true,
            ':allow_remove' => $data['allow_remove'] ?? true,
            ':shareable' => $data['shareable'] ?? false
        ]);
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare("
            UPDATE discord_events_category 
            SET category = :category, 
                roles = :roles, 
                channel_id = :channel_id, 
                credits = :credits, 
                sell_group = :sell_group, 
                percentage = :percentage,
                allow_join = :allow_join,
                allow_maybe = :allow_maybe,
                allow_decline = :allow_decline,
                allow_remove = :allow_remove,
                shareable = :shareable
            WHERE id = :id
        ");
        
        $data['id'] = $id;
        // Default values for toggles if they weren't passed (e.g. from checkboxes)
        $data['allow_join'] = $data['allow_join'] ?? false;
        $data['allow_maybe'] = $data['allow_maybe'] ?? false;
        $data['allow_decline'] = $data['allow_decline'] ?? false;
        $data['allow_remove'] = $data['allow_remove'] ?? false;
        $data['shareable'] = $data['shareable'] ?? false;

        return $stmt->execute($data);
    }

    /**
     * Check if a category is marked as shareable for cross-org event sharing.
     *
     * @param int $categoryId
     * @return bool  True if events in this category can be shared via the collaboration system.
     */
    public function isShareable(int $categoryId): bool
    {
        $category = $this->getById($categoryId);
        if (!$category) {
            return false;
        }
        return $category->shareable;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM discord_events_category WHERE id = ?");
        return $stmt->execute([$id]);
    }

    public function getAvailableRolesForConfig(): array
    {
        $roleService = new \App\Service\RoleService();
        $available_roles = $roleService->getRolesForEventConfiguration();
        
        // Add special Unit Role option
        $available_roles[] = (object) [
            'discord_role_id' => SystemRole::UNIT_ROLE->value,
            'discord_role_name' => 'Unit Role',
            'system_role' => SystemRole::UNIT_ROLE->value
        ];

        return $available_roles;
    }

    public function getDistinctChannelIds(): array
    {
        $stmt = $this->db->query("SELECT DISTINCT channel_id FROM discord_events_category WHERE channel_id IS NOT NULL");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
