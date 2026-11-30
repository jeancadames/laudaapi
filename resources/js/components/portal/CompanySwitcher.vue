<script setup lang="ts">
/**
 * Cambio de empresa en la tarjeta del menú (C15).
 *
 * Contrato (HandleInertiaRequests + PortalCompanyController):
 * - `availableCompanies`: [{ id, name, role }] de las empresas activas de la
 *   persona; `activeCompany.id` marca la que se está viendo.
 * - `POST /app/empresa` con `company_id` → 303 a /app. Se sigue la
 *   redirección para que menú, permisos y datos lleguen de la nueva empresa.
 * Con una sola empresa este componente no se muestra.
 */
import { router, usePage } from '@inertiajs/vue3';
import { Check, ChevronDown, LoaderCircle } from 'lucide-vue-next';
import { computed, nextTick, ref } from 'vue';
import { useSidebar } from '@/components/ui/sidebar';

type CompanyOption = { id: number; name: string; role: string | null };

const page = usePage();
const { isMobile, setOpenMobile } = useSidebar();

const options = computed(
    () => (page.props.availableCompanies ?? []) as CompanyOption[],
);
const activeId = computed(
    () => (page.props.activeCompany as { id?: number } | null)?.id ?? null,
);

const open = ref(false);
const switchingTo = ref<number | null>(null);
const error = ref('');
const list = ref<HTMLElement | null>(null);

const roleLabel = (role: string | null) =>
    role === 'owner' || role === 'admin' ? 'Administras' : 'Acceso de usuario';

async function toggle() {
    open.value = !open.value;
    error.value = '';

    if (open.value) {
        await nextTick();
        list.value
            ?.querySelector<HTMLButtonElement>('button[aria-current="true"]')
            ?.focus();
    }
}

function choose(option: CompanyOption) {
    if (option.id === activeId.value) {
        open.value = false;

        return;
    }

    switchingTo.value = option.id;
    error.value = '';

    router.post(
        '/app/empresa',
        { company_id: option.id },
        {
            onError: () => {
                error.value =
                    'No pudimos cambiar a esa empresa. Actualiza la página e inténtalo de nuevo.';
            },
            onFinish: () => {
                switchingTo.value = null;
            },
            onSuccess: () => {
                open.value = false;
                // En móvil el menú se cierra para que se vea el nuevo Inicio.
                if (isMobile.value) setOpenMobile(false);
            },
        },
    );
}
</script>

<template>
    <div v-if="options.length > 1" class="mt-2">
        <button
            type="button"
            class="flex min-h-9 w-full items-center justify-between gap-2 rounded-md bg-white/5 px-2 text-[11px] font-semibold text-white/80 transition hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-white/60"
            :aria-expanded="open"
            aria-controls="company-switcher-list"
            @click="toggle"
        >
            Cambiar de empresa
            <span class="flex items-center gap-1 text-white/50">
                {{ options.length }}
                <ChevronDown
                    class="h-3.5 w-3.5 transition-transform"
                    :class="open ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </span>
        </button>

        <ul
            v-show="open"
            id="company-switcher-list"
            ref="list"
            class="mt-1 space-y-1"
            aria-label="Tus empresas"
        >
            <li v-for="option in options" :key="option.id">
                <button
                    type="button"
                    class="flex w-full items-start gap-2 rounded-md px-2 py-2 text-left transition focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-white/60 disabled:cursor-wait"
                    :class="
                        option.id === activeId
                            ? 'bg-white/10 text-white'
                            : 'text-white/75 hover:bg-white/5 hover:text-white'
                    "
                    :aria-current="option.id === activeId ? 'true' : undefined"
                    :disabled="switchingTo !== null"
                    @click="choose(option)"
                >
                    <span
                        class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center"
                    >
                        <LoaderCircle
                            v-if="switchingTo === option.id"
                            class="h-3.5 w-3.5 animate-spin"
                            aria-hidden="true"
                        />
                        <Check
                            v-else-if="option.id === activeId"
                            class="h-3.5 w-3.5 text-red-400"
                            aria-hidden="true"
                        />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-xs font-semibold break-words">
                            {{ option.name }}
                        </span>
                        <span class="block text-[11px] text-white/55">
                            {{
                                switchingTo === option.id
                                    ? 'Cambiando…'
                                    : option.id === activeId
                                      ? `Estás aquí · ${roleLabel(option.role)}`
                                      : roleLabel(option.role)
                            }}
                        </span>
                    </span>
                </button>
            </li>
        </ul>

        <p
            v-if="error"
            role="alert"
            class="mt-2 rounded-md bg-red-500/15 px-2 py-1.5 text-[11px] text-red-200"
        >
            {{ error }}
        </p>
    </div>
</template>
