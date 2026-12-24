<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property list<string> $capabilities
 * @property bool $is_system
 */
final class StaffRole extends Model
{
    public const OWNER = 'owner';

    protected $table = 'staff_roles';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['capabilities' => 'array', 'is_system' => 'boolean'];
    }

    protected static function booted(): void
    {
        self::saving(function (self $role): void {
            if ($role->exists && $role->getOriginal('slug') === self::OWNER && $role->isDirty(['slug', 'capabilities'])) {
                throw new LogicException('The Owner role cannot be changed.');
            }

            $role->capabilities = array_values(array_intersect(Capability::values(), $role->capabilities));
        });

        self::deleting(function (self $role): void {
            if ($role->is_system) {
                throw new LogicException('System roles cannot be deleted.');
            }
        });
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'staff_role_id');
    }

    public function isOwner(): bool
    {
        return $this->slug === self::OWNER;
    }

    public function allows(Capability $capability): bool
    {
        return $this->isOwner() || in_array($capability->value, $this->capabilities, true);
    }

    /**
     * Default roles from the Super Admin User Journey (section 1.1).
     *
     * @return array<string, array{name: string, capabilities: list<Capability>}>
     */
    public static function defaults(): array
    {
        return [
            self::OWNER => ['name' => 'Owner', 'capabilities' => Capability::cases()],
            'support' => ['name' => 'Support', 'capabilities' => [
                Capability::ViewDashboard, Capability::ViewMembers, Capability::EditMemberContact,
                Capability::ViewOrders, Capability::RefundOrders, Capability::ViewLedger, Capability::ViewIntegrations, Capability::ReviewSites, Capability::ManageComms, Capability::ManageHelp,
                Capability::AnswerSupport,
            ]],
            'compliance' => ['name' => 'Compliance', 'capabilities' => [
                Capability::ViewDashboard, Capability::ViewMembers, Capability::ReviewKyc,
                Capability::ManagePrivacy, Capability::ViewAuditLog, Capability::ReviewRisk, Capability::ManageDisclosure, Capability::ReviewSites, Capability::ManageAcademy, Capability::ManageRecognition, Capability::ManageComms, Capability::ManageHelp, Capability::ManageWebsite,
            ]],
            'finance' => ['name' => 'Finance', 'capabilities' => [
                Capability::ViewDashboard, Capability::ViewMembers, Capability::ViewOrders, Capability::RefundOrders,
                Capability::ViewLedger, Capability::ManagePayouts, Capability::ViewCompPlan, Capability::ViewTax, Capability::ExportTax,
                Capability::ViewIntegrations, Capability::ReviewRisk,
            ]],
        ];
    }
}
