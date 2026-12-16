import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export function usePermissions() {
    const page = usePage();

    const permissions = computed(() => page.props.auth?.permissions || []);
    const roles = computed(() => page.props.auth?.roles || []);

    const hasPermission = (permission) => {
        return permissions.value.includes(permission);
    };

    const hasRole = (role) => {
        return roles.value.includes(role);
    };

    // Controlado por el permiso collection.view_global_totals.
    const canViewGlobalMoneyTotals = computed(() => {
        return page.props.auth?.can_view_global_money_totals ?? permissions.value.includes('collection.view_global_totals');
    });

    return { hasPermission, hasRole, canViewGlobalMoneyTotals };
}