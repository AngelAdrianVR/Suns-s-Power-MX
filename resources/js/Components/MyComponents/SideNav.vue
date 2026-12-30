<template>
    <div class="h-full py-3 pl-3">
        <!-- Contenedor flotante tipo "iPhone" / Glassmorphism (Solo Light Mode) -->
        <div class="flex flex-col h-full bg-white/90 backdrop-blur-xl border border-white/50 shadow-[0_8px_30px_rgb(0,0,0,0.04)] rounded-3xl overflow-hidden transition-all duration-300">
            
            <!-- Logo Section -->
            <div class="flex flex-col items-center justify-center pt-5 pb-3">
                <div class="relative group cursor-pointer">
                    <div class="absolute -inset-1 bg-gradient-to-r from-blue-300 to-purple-300 rounded-full blur opacity-20 group-hover:opacity-40 transition duration-500"></div>
                    <figure class="relative w-12 h-12 bg-white rounded-2xl shadow-sm border border-gray-100 flex items-center justify-center overflow-hidden">
                        <img src="@/../../public/images/isologo-suns-power-mx.png" onerror="this.src='https://ui-avatars.com/api/?name=Solar+ERP&background=0D8ABC&color=fff&rounded=true&font-size=0.4'" alt="Logo" class="w-full h-full object-cover" />
                    </figure>
                </div>
                <h1 class="mt-2 font-bold text-[12px] tracking-widest uppercase text-blue-900">Sun's Power MX</h1>
            </div>

            <!-- Scrollable Menu Area -->
            <n-scrollbar class="flex-1 px-2 py-1">
                <div class="space-y-1">
                    <template v-for="(item, index) in filteredMenu" :key="index">
                        
                        <!-- Item Simple -->
                        <Link v-if="!item.children" :href="item.route ? route(item.route) : '#'" 
                            class="group flex items-center px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-200 ease-in-out relative"
                            :class="item.active 
                                ? 'bg-blue-50 text-blue-600 font-semibold shadow-sm border border-blue-100' 
                                : 'text-gray-500 hover:bg-gray-50 hover:text-gray-900'">
                            
                            <!-- Icono -->
                            <span class="mr-2.5 transition-transform duration-300 group-hover:scale-105" :class="item.active ? 'text-blue-600' : 'text-gray-400 group-hover:text-gray-600'" v-html="item.icon"></span>
                            
                            <!-- Etiqueta -->
                            <span class="truncate">{{ item.label }}</span>

                            <!-- Active Indicator (Punto) -->
                            <div v-if="item.active" class="absolute right-2 w-1.5 h-1.5 bg-blue-500 rounded-full shadow-sm"></div>
                        </Link>

                        <!-- Item con Dropdown -->
                        <div v-else class="space-y-1">
                            <button @click="toggleDropdown(item.label)" 
                                class="w-full flex items-center justify-between px-3 py-2.5 text-sm font-medium rounded-xl transition-all duration-200 text-gray-500 hover:bg-gray-50 hover:text-gray-900 group focus:outline-none"
                                :class="{'bg-gray-50 text-gray-800': item.isOpen}">
                                <div class="flex items-center truncate">
                                    <span class="mr-2.5 transition-colors" :class="item.isOpen ? 'text-gray-600' : 'text-gray-400 group-hover:text-gray-600'" v-html="item.icon"></span>
                                    <span class="truncate">{{ item.label }}</span>
                                </div>
                                <div class="flex items-center gap-1.5 flex-shrink-0">
                                    <span
                                        v-if="item.alertCount > 0"
                                        class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1.5 rounded-full bg-red-500 text-white text-[10px] font-bold shadow-sm"
                                    >
                                        {{ item.alertCount }}
                                    </span>
                                    <n-icon size="14" class="text-gray-400 transition-transform duration-300" :class="{'rotate-90': item.isOpen}">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M13.1717 12.0007L8.22192 7.05093L9.63614 5.63672L16.0001 12.0007L9.63614 18.3646L8.22192 16.9504L13.1717 12.0007Z"></path></svg>
                                    </n-icon>
                                </div>
                            </button>

                            <!-- Submenú -->
                            <div v-show="item.isOpen" class="pl-3 pr-1 space-y-0.5 overflow-hidden">
                                <Link v-for="(subItem, subIndex) in item.children" :key="subIndex" 
                                    :href="route(subItem.route)"
                                    class="flex items-center justify-between gap-2 px-3 py-2 text-[11px] font-medium rounded-lg transition-colors border-l-2 ml-2"
                                    :class="subItem.active 
                                        ? 'border-blue-500 bg-blue-50/50 text-blue-700' 
                                        : 'border-transparent text-gray-400 hover:text-gray-700 hover:border-gray-200'">
                                    <span class="truncate">{{ subItem.label }}</span>
                                    <span
                                        v-if="subItem.badge > 0"
                                        class="inline-flex items-center justify-center min-w-[16px] h-4 px-1 rounded-full bg-red-500 text-white text-[9px] font-bold shadow-sm flex-shrink-0"
                                    >
                                        {{ subItem.badge }}
                                    </span>
                                </Link>
                            </div>
                        </div>

                    </template>
                </div>
            </n-scrollbar>

            <!-- User Footer -->
            <div class="p-2 mt-auto">
                <div @click="$inertia.visit(route('profile.show'))" :class="{'border border-blue-700 !bg-blue-100' : route().current('profile.show')}"
                    class="bg-gray-50 rounded-2xl p-2 flex items-center justify-between border border-gray-100 cursor-pointer hover:bg-blue-100">
                    <div class="flex items-center space-x-2 overflow-hidden">
                         <n-avatar
                            round
                            :size="32"
                            :src="$page.props.auth.user.profile_photo_url"
                            :fallback-src="'https://ui-avatars.com/api/?name=' + $page.props.auth.user.name"
                        />
                        <div class="flex flex-col truncate max-w-[80px]">
                            <span class="text-[12px] font-bold text-gray-700 truncate">{{ $page.props.auth.user.name }}</span>
                            <span class="text-[10px] text-gray-400 truncate">Ver perfil</span>
                        </div>
                    </div>
                    
                    <!-- Logout Button -->
                    <n-tooltip trigger="hover" placement="right">
                        <template #trigger>
                            <button @click.stop="logout" class="text-gray-400 hover:text-red-500 transition-colors p-1.5 hover:bg-white hover:shadow-sm rounded-full">
                                <svg xmlns="http://www.w3.org/2000/svg" class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                                </svg>
                            </button>
                        </template>
                        Cerrar Sesión
                    </n-tooltip>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { Link, router } from '@inertiajs/vue3';
import { NScrollbar, NAvatar, NIcon, NTooltip } from 'naive-ui';

export default {
    name: 'SideNav',
    components: {
        Link,
        NScrollbar,
        NAvatar,
        NIcon,
        NTooltip
    },
    data() {
        return {
            openMenus: {}, 
        }
    },
    computed: {
        menuItems() {
            const current = (routePattern) => route().current(routePattern);
            const user = this.$page.props.auth.user;
            const hasPermission = (permission) => this.$page.props.auth.permissions?.includes(permission);
            const receptionAlerts = this.$page.props.payment_reception_alerts || {};
            const pendingForMe = Number(receptionAlerts.pending_for_me || 0);
            // Solo con el permiso "Ver todas las confirmaciones de pago" se muestra la sección.
            const canViewConfirmations = Boolean(receptionAlerts.can_view);
            const breakdownAlerts = this.$page.props.material_breakdown_alerts || {};
            const canViewPendingBreakdowns = Boolean(breakdownAlerts.can_view);
            const pendingBreakdowns = Number(breakdownAlerts.pending_count || 0);

            const icons = {
                dashboard: '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" /></svg>',
                pms: '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" /></svg>',
                products: '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>',
                warehouse: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Z" /></svg>',
                orders: '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>',
                purchases: '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z" /></svg>',
                clients: '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" /></svg>',
                cobranza: '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>',
                users: '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>',
                hr: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="size-5"><path stroke-linecap="round" stroke-linejoin="round" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5zm6-10.125a1.875 1.875 0 11-3.75 0 1.875 1.875 0 013.75 0zm1.294 6.336a6.721 6.721 0 01-3.17.789 6.721 6.721 0 01-3.168-.789 3.376 3.376 0 016.338 0z" /></svg>',
                tickets: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z" /></svg>',
                settings: '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>',
                updates: '<svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z" /></svg>',
            };

            return [
                {
                    label: 'Dashboard',
                    icon: icons.dashboard,
                    route: 'dashboard',
                    active: current('dashboard'),
                    show: true
                },
                {
                    label: 'Tareas', 
                    icon: icons.pms,
                    route: 'tasks.index',
                    active: current('tasks.*'),
                    show: hasPermission('pms.index')
                },
                {
                    label: 'Productos',
                    icon: icons.products,
                    route: 'products.index',
                    active: current('products.*'),
                    show: hasPermission('products.index')
                },
                {
                    label: 'Tickets',
                    icon: icons.tickets,
                    route: 'tickets.index', 
                    active: current('tickets.*'),
                    show: hasPermission('tickets.index')
                },
                {
                    label: 'Almacén',
                    icon: icons.warehouse,
                    route: 'warehouse.reconciliations.index',
                    active: current('warehouse.*'),
                    show: hasPermission('warehouse.reconciliation'),
                    children: [
                        {
                            label: 'Conciliaciones',
                            route: 'warehouse.reconciliations.index',
                            active: current('warehouse.reconciliations.*'),
                            show: hasPermission('warehouse.reconciliation')
                        },
                    ]
                },
                {
                    label: 'Servicios',
                    icon: icons.orders,
                    route: 'technical-visits.index',
                    active: current('technical-visits.*') || current('service-orders.*'),
                    show: hasPermission('technical_visits.index') || hasPermission('service_orders.index') || canViewPendingBreakdowns,
                    alertCount: canViewPendingBreakdowns ? pendingBreakdowns : 0,
                    children: [
                        {
                            label: 'Visitas Técnicas',
                            route: 'technical-visits.index',
                            active: current('technical-visits.*'),
                            show: hasPermission('technical_visits.index')
                        },
                        {
                            label: 'Órdenes Servicio',
                            route: 'service-orders.index',
                            active: current('service-orders.*'),
                            show: hasPermission('service_orders.index')
                        },
                        {
                            label: 'Despieces pendientes',
                            route: 'service-orders.breakdowns.pending',
                            active: current('service-orders.breakdowns.*'),
                            show: canViewPendingBreakdowns,
                            badge: pendingBreakdowns
                        }
                    ]
                },
                {
                    label: 'Compras',
                    icon: icons.purchases,
                    route: 'purchases.index',
                    active: current('purchases.*') || current('suppliers.*'),
                    show: hasPermission('purchases.index') || hasPermission('suppliers.index'),
                    children: [
                        {
                            label: 'Proveedores',
                            route: 'suppliers.index',
                            active: current('suppliers.*'),
                            show: hasPermission('suppliers.index')
                        },
                        {
                            label: 'Órdenes',
                            route: 'purchases.index',
                            active: current('purchases.*'),
                            show: hasPermission('purchases.index')
                        }
                    ]
                },
                {
                    label: 'Clientes',
                    icon: icons.clients,
                    route: 'clients.index',
                    active: current('clients.*') || current('portal-clientes.*') || current('portal-abonos.*'),
                    show: hasPermission('clients.index') || hasPermission('validar_abonos'),
                    children: [
                        {
                            label: 'Cartera de clientes',
                            route: 'clients.index',
                            active: current('clients.*'),
                            show: hasPermission('clients.index')
                        },
                        {
                            label: 'Portal de clientes',
                            route: 'portal-clientes.index',
                            active: current('portal-clientes.*') || current('portal-abonos.*'),
                            show: hasPermission('validar_abonos')
                        }
                    ]
                },
                {
                    label: 'Cobranza',
                    icon: icons.cobranza,
                    route: 'clients.debt.index',
                    active: current('clients.debt.*') || current('clients.debt-report') || current('payment-receptions.*'),
                    show: hasPermission('collection.clients_debt') || canViewConfirmations,
                    alertCount: pendingForMe,
                    children: [
                        {
                            label: 'Cartera de deuda',
                            route: 'clients.debt.index',
                            active: current('clients.debt.*') || current('clients.debt-report'),
                            show: hasPermission('collection.clients_debt'),
                        },
                        {
                            label: 'Confirmación de pagos',
                            route: 'payment-receptions.index',
                            active: current('payment-receptions.*'),
                            show: canViewConfirmations,
                            badge: pendingForMe,
                        }
                    ]
                },
                {
                    label: 'Contratos',
                    icon: icons.dashboard,
                    route: 'dashboard', 
                    active: current('dashboard.*'), // Placeholder
                    show: false // Oculto hasta implementar
                },
                {
                    label: 'Recursos Humanos',
                    icon: icons.hr,
                    route: 'attendance.index',
                    active: current('attendance.*') || current('users.*'),
                    show: hasPermission('attendance.manage') || hasPermission('users.index'),
                    children: [
                        {
                            label: 'Asistencias',
                            route: 'attendance.index',
                            active: current('attendance.*'),
                            show: hasPermission('attendance.manage')
                        },
                        {
                            label: 'Usuarios',
                            route: 'users.index',
                            active: current('users.*'),
                            show: hasPermission('users.index')
                        }
                    ]
                },
                {
                    label: 'Actualizaciones',
                    icon: icons.updates,
                    route: 'updates.index',
                    active: current('updates.*'),
                    show: hasPermission('updates.index')
                },
                {
                    label: 'Configuraciones',
                    icon: icons.settings,
                    route: 'roles.index', 
                    active: current('roles.*') || current('task-templates.*') || current('service-documentation.*') || current('process-flow.*') || current('settings.*'), 
                    show: hasPermission('roles.index') || hasPermission('task-templates.index') || hasPermission('service_documentation.config') || hasPermission('settings.general'),
                    children: [
                        {
                            label: 'Generales',
                            route: 'settings.general.index',
                            active: current('settings.*'),
                            show: hasPermission('settings.general')
                        },
                        {
                            label: 'Roles y Permisos',
                            route: 'roles.index',
                            active: current('roles.*'),
                            show: hasPermission('roles.index')
                        },
                        {
                            label: 'Tipos de sistemas y ajustes',
                            route: 'task-templates.index',
                            active: current('task-templates.*'),
                            show: hasPermission('task-templates.index')
                        },
                        {
                            label: 'Documentación de servicio',
                            route: 'service-documentation.index',
                            active: current('service-documentation.*'),
                            show: hasPermission('service_documentation.config')
                        },
                        {
                            label: 'Diagrama de procesos',
                            route: 'process-flow.index',
                            active: current('process-flow.*'),
                            show: hasPermission('settings.general')
                        },
                    ]
                },
            ];
        },
        filteredMenu() {
            return this.menuItems
                .filter(item => item.show)
                .map(item => {
                    if (item.children) {
                        const visibleChildren = item.children.filter(child => child.show !== false);
                        const isActiveGroup = visibleChildren.some(child => child.active) || item.active;
                        
                        return {
                            ...item,
                            children: visibleChildren,
                            // Las alertas se muestran en el grupo y en el submenú,
                            // pero el grupo no se despliega automáticamente por tener pendientes.
                            isOpen: this.openMenus[item.label] !== undefined
                                ? this.openMenus[item.label]
                                : isActiveGroup
                        };
                    }
                    return item;
                })
                .filter(item => !item.children || item.children.length > 0);
        }
    },
    methods: {
        toggleDropdown(label) {
            if (this.openMenus[label] === undefined) {
                const item = this.filteredMenu.find(i => i.label === label);
                this.openMenus[label] = !item.isOpen;
            } else {
                this.openMenus[label] = !this.openMenus[label];
            }
        },
        logout() {
            router.post(route('logout'));
        }
    }
}
</script>