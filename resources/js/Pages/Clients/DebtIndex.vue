<script setup>
import AppLayout from '@/Layouts/AppLayout.vue';
import ClientDebtTab from './Components/ClientDebtTab.vue';
</script>

<template>
    <AppLayout title="Cartera de deuda">
        <div class="py-8 min-h-screen">
            <div class="max-w-[90rem] mx-auto sm:px-6 lg:px-8">
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 sm:p-6">
                    <ClientDebtTab />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
