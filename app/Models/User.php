<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class User extends Authenticatable implements HasMedia
{
    use HasApiTokens;
    use HasRoles;
    use InteractsWithMedia;

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory;
    use HasProfilePhoto;
    use Notifiable;
    use TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name', // Legacy (Nombre completo concatenado)
        'first_name',
        'paternal_surname',
        'maternal_surname',
        'email',
        'password',
        'branch_id',
        'is_active',
        'phone', // Whatsapp
        
        // Datos Legales
        'birth_date',
        'curp',
        'rfc',
        'nss',
        'ine_number',

        // Domicilio
        'street',
        'exterior_number',
        'interior_number',
        'neighborhood',
        'zip_code',
        'municipality',
        'state',
        'address_references',
        'cross_streets',

        // Datos Bancarios
        'bank_account_holder',
        'bank_name',
        'bank_clabe',
        'bank_account_number',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'profile_photo_url',
        'full_name_label', // Opcional: para usar en frontend si se desea
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birth_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    // --- Accessors ---

    /**
     * Habilita el acceso a totales y proyecciones generales de dinero.
     * Se controla con el permiso "collection.view_global_totals" desde Roles y Permisos.
     */
    public function canViewGlobalMoneyTotals(): bool
    {
        return $this->checkPermissionTo('collection.view_global_totals');
    }

    /**
     * Normaliza el nombre de un rol (minúsculas y sin acentos) para comparaciones flexibles.
     */
    private function normalizedRoleNames(): array
    {
        return $this->getRoleNames()
            ->map(fn ($role) => str_replace(
                ['á', 'é', 'í', 'ó', 'ú', 'ü'],
                ['a', 'e', 'i', 'o', 'u', 'u'],
                mb_strtolower(trim((string) $role))
            ))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Puesto del colaborador para el flujo de recepción de pagos en efectivo.
     */
    public function jobPositionLabel(): string
    {
        foreach ($this->normalizedRoleNames() as $role) {
            if (str_contains($role, 'director') && str_contains($role, 'general')) {
                return 'Director General';
            }
            if (str_contains($role, 'gerente') && str_contains($role, 'comercial')) {
                return 'Gerente Comercial';
            }
            if (str_contains($role, 'gerente') && str_contains($role, 'operaciones')) {
                return 'Gerente de Operaciones';
            }
            if (str_contains($role, 'asesor')) {
                return 'Asesor Comercial';
            }
            if (str_contains($role, 'comisionista')) {
                return 'Comisionista';
            }
            if (str_contains($role, 'ingeniero')) {
                return 'Ingeniero responsable';
            }
            if (str_contains($role, 'tecnico')) {
                return 'Técnico instalador';
            }
            if (str_contains($role, 'almacenista')) {
                return 'Almacenista';
            }
            if (str_contains($role, 'ejecutivo')) {
                return 'Ejecutivo de atención al cliente';
            }
        }

        return $this->getRoleNames()->first() ?: 'Colaborador';
    }

    /**
     * Rol Gerente Comercial: firma la confirmación de Gerencia y verifica el monto.
     */
    public function isGerenteComercial(): bool
    {
        foreach ($this->normalizedRoleNames() as $role) {
            if (str_contains($role, 'gerente') && str_contains($role, 'comercial')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rol Gerente de Operaciones: firma la confirmación de Gerencia y verifica el monto.
     */
    public function isGerenteOperaciones(): bool
    {
        foreach ($this->normalizedRoleNames() as $role) {
            if (str_contains($role, 'gerente') && str_contains($role, 'operaciones')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rol Director General: resuelve irregularidades y confirma el recibido al final del flujo.
     */
    public function isDirectorGeneral(): bool
    {
        foreach ($this->normalizedRoleNames() as $role) {
            if (str_contains($role, 'director') && str_contains($role, 'general')) {
                return true;
            }
        }

        return false;
    }

    public function hasPaymentConfirmationRole(): bool
    {
        return $this->checkPermissionTo('collection.confirm_receptions') || $this->isDirectorGeneral();
    }

    public function isTecnicoInstalador(): bool
    {
        foreach ($this->normalizedRoleNames() as $role) {
            if (str_contains($role, 'tecnico')) {
                return true;
            }
        }

        return false;
    }

    public function isIngenieroResponsable(): bool
    {
        foreach ($this->normalizedRoleNames() as $role) {
            if (str_contains($role, 'ingeniero')) {
                return true;
            }
        }

        return false;
    }

    public function isAlmacenista(): bool
    {
        foreach ($this->normalizedRoleNames() as $role) {
            if (str_contains($role, 'almacen')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ingeniero Responsable, Gerente de Operaciones y Almacenista pueden consultar
     * las conciliaciones de materiales del almacén.
     */
    public function canViewMaterialReconciliations(): bool
    {
        return $this->checkPermissionTo('warehouse.reconciliation')
            || $this->isIngenieroResponsable()
            || $this->isGerenteOperaciones()
            || $this->isAlmacenista();
    }

    /**
     * Gerente de Operaciones consulta la lista de clientes y los importes del sistema.
     */
    public function canViewClientsDirectory(): bool
    {
        return $this->checkPermissionTo('clients.index') || $this->isGerenteOperaciones();
    }

    public function canViewSalesAmounts(): bool
    {
        return $this->checkPermissionTo('sales.view_sales_amount') || $this->isGerenteOperaciones();
    }

    public function canViewClientBalance(): bool
    {
        return $this->checkPermissionTo('clients.view_balance') || $this->isGerenteOperaciones();
    }

    public function canViewPaymentSchedule(): bool
    {
        return $this->checkPermissionTo('collection.show') || $this->isGerenteOperaciones();
    }

    /**
     * Gerencia o Dirección (Gerente Comercial, Gerente de Operaciones, Director General).
     */
    public function isManagementRole(): bool
    {
        return $this->isGerenteComercial() || $this->isGerenteOperaciones() || $this->isDirectorGeneral();
    }

    /**
     * Puede crear/editar el borrador inicial de un despiece de materiales.
     */
    public function canCreateMaterialBreakdown(): bool
    {
        return $this->checkPermissionTo('service_orders.breakdowns.create');
    }

    /**
     * Puede firmar las modificaciones que realiza al despiece.
     */
    public function canSignMaterialBreakdownModifications(): bool
    {
        return $this->checkPermissionTo('service_orders.breakdowns.sign');
    }

    /**
     * Puede aprobar despieces elaborados por técnicos instaladores.
     */
    public function canApproveMaterialBreakdown(): bool
    {
        return $this->checkPermissionTo('service_orders.breakdowns.approve');
    }

    /**
     * Puede consultar la lista de despieces pendientes por aprobar.
     */
    public function canViewPendingMaterialBreakdowns(): bool
    {
        return $this->checkPermissionTo('service_orders.breakdowns.view_pending')
            || $this->isDirectorGeneral();
    }

    /**
     * Puede corregir listas de despieces de técnicos instaladores.
     */
    public function canCorrectMaterialBreakdown(): bool
    {
        return $this->checkPermissionTo('service_orders.breakdowns.correct');
    }

    /**
     * Compatibilidad con el flujo anterior: crear/editar incluye correcciones.
     */
    public function canEditMaterialBreakdown(): bool
    {
        return $this->canCreateMaterialBreakdown() || $this->canCorrectMaterialBreakdown();
    }

    /**
     * Gerencia y Operaciones (más Dirección) pueden editar cantidades,
     * agregar o eliminar materiales del despiece, dejando historial de cambios.
     */
    public function canManageMaterialBreakdownItems(): bool
    {
        return $this->isGerenteComercial()
            || $this->isGerenteOperaciones()
            || $this->isDirectorGeneral();
    }

    /**
     * Compatibilidad con el flujo anterior: confirmar es aprobar.
     */
    public function canConfirmMaterialBreakdown(): bool
    {
        return $this->canApproveMaterialBreakdown();
    }

    /**
     * Los costos de productos solo son visibles para Gerente Comercial y Director General.
     */
    public function canViewProductCosts(): bool
    {
        return ($this->isGerenteComercial() || $this->isDirectorGeneral())
            && $this->checkPermissionTo('products.view_costs');
    }

    /**
     * Gerencia: puede firmar la confirmación de Gerencia (Comercial u Operaciones).
     */
    public function isPaymentManager(): bool
    {
        return $this->checkPermissionTo('collection.confirm_receptions');
    }

    /**
     * Dirección: solo Director General resuelve irregularidades y confirma el recibido.
     */
    public function isPaymentApprover(): bool
    {
        return $this->isDirectorGeneral();
    }

    /**
     * Acceso a la sección "Confirmación de pagos" (Cobranza).
     * Se controla con el permiso "Ver todas las confirmaciones de pago".
     */
    public function canAccessPaymentConfirmations(): bool
    {
        return $this->checkPermissionTo('collection.view_payment_confirmations');
    }

    /**
     * Filtra usuarios que tengan un permiso (directo o mediante su rol), sin depender
     * del nombre de ningún rol. No lanza error si el permiso no existe.
     */
    public function scopeHavingPermission($query, string $permission)
    {
        return $query->where(function ($builder) use ($permission) {
            $builder->whereHas('permissions', fn ($q) => $q->where('name', $permission))
                ->orWhereHas('roles.permissions', fn ($q) => $q->where('name', $permission));
        });
    }

    public function getFullNameLabelAttribute(): string
    {
        return trim("{$this->first_name} {$this->paternal_surname} {$this->maternal_surname}");
    }

    // --- Relaciones ---

    /**
     * Relación con la Sucursal (Branch).
     */
    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Relación con Beneficiarios (1 a Muchos).
     */
    public function beneficiaries(): HasMany
    {
        return $this->hasMany(Beneficiary::class);
    }

    /**
     * Relación Polimórfica para Contactos de Emergencia.
     */
    public function contacts(): MorphMany
    {
        return $this->morphMany(Contact::class, 'contactable');
    }

    // Tareas asignadas AL usuario
    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assigned_to');
    }

    // Tareas creadas POR el usuario
    public function createdTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'created_by');
    }

    // Ventas realizadas
    public function sales(): HasMany
    {
        return $this->hasMany(ServiceOrder::class, 'sales_rep_id');
    }

    // Instalaciones/Mantenimientos asignados como técnico
    public function technicalServices(): HasMany
    {
        return $this->hasMany(ServiceOrder::class, 'technician_id');
    }

    public function tasks()
    {
        return $this->belongsToMany(Task::class, 'task_user');
    }
}