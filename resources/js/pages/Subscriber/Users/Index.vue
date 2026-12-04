<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ChevronDown,
    KeyRound,
    RefreshCw,
    UserPlus,
    UsersRound,
    UserX,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

import EmptyState from '@/components/panel/EmptyState.vue';
import StatusPill from '@/components/panel/StatusPill.vue';
import { panelButton, panelCard } from '@/components/panel/ui';
import { portalButton } from '@/components/portal/buttons';
import PortalPage from '@/components/portal/PortalPage.vue';
import PortalSection from '@/components/portal/PortalSection.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { plainError } from '@/lib/portalErrors';
import type { BreadcrumbItem } from '@/types';

type RoleValue = 'owner' | 'admin' | 'member';

type Member = {
    id: number;
    name: string;
    email: string;
    global_role: string;
    role: RoleValue;
    active: boolean;
    email_verified: boolean;
    created_at: string | null;
};

type RoleOption = {
    value: RoleValue;
    label: string;
    description: string;
};

const props = defineProps<{
    subscriber: {
        id: number;
        name: string;
    };
    members: Member[];
    role_options: RoleOption[];
    summary: {
        total: number;
        active: number;
        admins: number;
        owners: number;
    };
    current_user_id: number;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inicio', href: '/app' },
    { title: 'Usuarios', href: '/subscriber/users' },
];

const form = useForm<{
    name: string;
    email: string;
    role: RoleValue;
}>({
    name: '',
    email: '',
    role: 'member',
});

const roleDrafts = ref<Record<number, RoleValue>>(
    Object.fromEntries(props.members.map((member) => [member.id, member.role])),
);

const query = ref('');

const filteredMembers = computed(() => {
    const term = query.value.trim().toLowerCase();

    if (!term) return props.members;

    return props.members.filter((member) =>
        [member.name, member.email, member.role].some((value) =>
            value.toLowerCase().includes(term),
        ),
    );
});

const roleLabel = (role: RoleValue) =>
    props.role_options.find((option) => option.value === role)?.label ?? role;

const roleDescription = (role: RoleValue) =>
    props.role_options.find((option) => option.value === role)?.description ??
    '';

/** El formulario de alta se abre con el botón; así la lista queda a la vista. */
const adding = ref(false);

const submit = () => {
    form.post('/subscriber/users', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            form.role = 'member';
            adding.value = false;
        },
    });
};

const cancelAdding = () => {
    form.reset();
    form.clearErrors();
    form.role = 'member';
    adding.value = false;
};

/** Persona cuyas opciones están abiertas: una a la vez. */
const openId = ref<number | null>(null);

const toggleOptions = (member: Member) => {
    confirmingId.value = null;
    roleDrafts.value[member.id] = member.role;
    openId.value = openId.value === member.id ? null : member.id;
};

const initials = (name: string) =>
    name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('') || '?';

const teamSummary = computed(() => {
    const { active, admins } = props.summary;
    const enter =
        active === 1
            ? '1 persona puede entrar'
            : `${active} personas pueden entrar`;
    const manage =
        admins === 1
            ? '1 administra la cuenta'
            : `${admins} administran la cuenta`;

    return `${enter} · ${manage}.`;
});

const updateRole = (member: Member) => {
    const role = roleDrafts.value[member.id] ?? member.role;

    router.patch(
        `/subscriber/users/${member.id}/role`,
        { role },
        { preserveScroll: true },
    );
};

/** Persona cuya desactivación se está confirmando (la confirmación aparece en su fila). */
const confirmingId = ref<number | null>(null);

const toggleActive = (member: Member) => {
    if (member.active && confirmingId.value !== member.id) {
        confirmingId.value = member.id;
        return;
    }

    confirmingId.value = null;
    router.patch(
        `/subscriber/users/${member.id}/active`,
        {},
        { preserveScroll: true },
    );
};

const resendAccess = (member: Member) => {
    router.post(
        `/subscriber/users/${member.id}/resend-access`,
        {},
        { preserveScroll: true },
    );
};
</script>

<template>
    <Head title="Usuarios" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PortalPage
            :eyebrow="props.subscriber.name"
            title="Usuarios"
            description="Decide quién de tu equipo entra a LAUDA. Lo que cada persona puede hacer dentro de una aplicación se ajusta en esa aplicación."
        >
            <template v-if="!adding" #actions>
                <button
                    type="button"
                    :class="panelButton.dark"
                    @click="adding = true"
                >
                    <UserPlus class="size-4" aria-hidden="true" />
                    Agregar a una persona
                </button>
            </template>

            <form
                v-if="adding"
                aria-labelledby="add-user-title"
                :class="[panelCard, 'panel-form space-y-5 p-5 sm:p-6']"
                @submit.prevent="submit"
            >
                <div>
                    <h2
                        id="add-user-title"
                        class="text-lg font-semibold text-slate-950 dark:text-white"
                    >
                        Agregar a una persona
                    </h2>
                    <p class="hint mt-1">
                        Si aún no tiene cuenta, la creamos y le enviamos un
                        correo para que elija su contraseña.
                    </p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label>
                            Nombre
                            <input
                                v-model="form.name"
                                type="text"
                                autocomplete="name"
                                placeholder="Nombre y apellido"
                            />
                        </label>
                        <p v-if="form.errors.name" class="field-error">
                            {{ plainError(form.errors.name) }}
                        </p>
                    </div>

                    <div>
                        <label>
                            Correo
                            <input
                                v-model="form.email"
                                type="email"
                                autocomplete="email"
                                placeholder="persona@empresa.com"
                            />
                        </label>
                        <p v-if="form.errors.email" class="field-error">
                            {{ plainError(form.errors.email) }}
                        </p>
                    </div>
                </div>

                <fieldset>
                    <legend class="group-label">Qué podrá hacer</legend>
                    <div class="mt-2 grid gap-3 md:grid-cols-3">
                        <label
                            v-for="option in props.role_options"
                            :key="option.value"
                            class="flex cursor-pointer items-start gap-3 rounded-xl border p-4"
                            :class="
                                form.role === option.value
                                    ? 'border-slate-950 bg-slate-50 dark:border-white dark:bg-slate-900'
                                    : 'border-slate-300 bg-white dark:border-slate-700 dark:bg-slate-950'
                            "
                        >
                            <input
                                v-model="form.role"
                                type="radio"
                                name="new-member-role"
                                :value="option.value"
                                class="mt-1 size-4 shrink-0 accent-slate-950 dark:accent-white"
                            />
                            <span>
                                <span
                                    class="block text-[15px] font-semibold text-slate-950 dark:text-white"
                                    >{{ option.label }}</span
                                >
                                <span class="hint block">{{
                                    option.description
                                }}</span>
                            </span>
                        </label>
                    </div>
                    <p v-if="form.errors.role" class="field-error">
                        {{ plainError(form.errors.role) }}
                    </p>
                </fieldset>

                <div class="flex flex-col gap-2 sm:flex-row">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        :class="panelButton.dark"
                    >
                        <UserPlus class="size-4" aria-hidden="true" />
                        {{ form.processing ? 'Agregando…' : 'Agregar' }}
                    </button>
                    <button
                        type="button"
                        :class="panelButton.secondary"
                        @click="cancelAdding"
                    >
                        Cancelar
                    </button>
                </div>
            </form>

            <PortalSection
                heading-id="team-title"
                title="Tu equipo"
                :count="props.members.length"
                :description="teamSummary"
            >
                <template v-if="props.members.length > 4" #aside>
                    <label class="panel-form w-full sm:w-72">
                        <span class="sr-only">Buscar en tu equipo</span>
                        <input
                            v-model="query"
                            type="search"
                            placeholder="Buscar por nombre o correo"
                            class="!mt-0"
                        />
                    </label>
                </template>

                <EmptyState
                    v-if="!filteredMembers.length"
                    :icon="UsersRound"
                    title="No encontramos a nadie con esa búsqueda"
                    text="Revisa cómo está escrito el nombre o el correo."
                />

                <ul
                    v-else
                    :class="[
                        panelCard,
                        'divide-y divide-slate-200/80 dark:divide-slate-800',
                    ]"
                >
                    <li v-for="member in filteredMembers" :key="member.id">
                        <div
                            class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:gap-4 sm:px-5"
                        >
                            <div class="flex min-w-0 flex-1 items-start gap-3">
                                <span
                                    class="flex size-11 shrink-0 items-center justify-center rounded-full bg-slate-100 text-[15px] font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                    aria-hidden="true"
                                    >{{ initials(member.name) }}</span
                                >
                                <div class="min-w-0">
                                    <h3
                                        class="flex flex-wrap items-center gap-x-2 gap-y-1 text-base leading-6 font-semibold break-words text-slate-950 dark:text-white"
                                    >
                                        {{ member.name }}
                                        <span
                                            v-if="
                                                member.id ===
                                                props.current_user_id
                                            "
                                            class="rounded-full bg-slate-100 px-2 py-0.5 text-[13px] font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-300"
                                            >Tú</span
                                        >
                                    </h3>
                                    <p
                                        class="text-sm leading-6 break-all text-slate-600 dark:text-slate-400"
                                    >
                                        {{ member.email }}
                                    </p>
                                    <p
                                        class="text-sm leading-6 text-slate-600 dark:text-slate-400"
                                    >
                                        <span
                                            class="font-semibold text-slate-800 dark:text-slate-200"
                                            >{{ roleLabel(member.role) }}</span
                                        >
                                        · {{ roleDescription(member.role) }}
                                    </p>
                                </div>
                            </div>

                            <div
                                class="flex flex-wrap items-center gap-3 sm:shrink-0 sm:justify-end"
                            >
                                <StatusPill v-if="!member.active" tone="neutral"
                                    >Inactivo</StatusPill
                                >
                                <StatusPill
                                    v-else-if="!member.email_verified"
                                    tone="waiting"
                                    >Correo sin confirmar</StatusPill
                                >
                                <StatusPill v-else tone="good"
                                    >Activo</StatusPill
                                >
                                <button
                                    v-if="member.id !== props.current_user_id"
                                    type="button"
                                    :class="panelButton.secondary"
                                    :aria-expanded="openId === member.id"
                                    :aria-controls="`member-options-${member.id}`"
                                    @click="toggleOptions(member)"
                                >
                                    <component
                                        :is="
                                            openId === member.id
                                                ? X
                                                : ChevronDown
                                        "
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    {{
                                        openId === member.id
                                            ? 'Cerrar'
                                            : 'Opciones'
                                    }}
                                    <span class="sr-only"
                                        >de {{ member.name }}</span
                                    >
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="openId === member.id"
                            :id="`member-options-${member.id}`"
                            class="panel-form divide-y divide-slate-200/80 border-t border-slate-200/80 bg-slate-50/70 px-4 sm:px-5 dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900/40"
                        >
                            <div
                                class="flex flex-col gap-3 py-4 sm:flex-row sm:items-end sm:justify-between"
                            >
                                <div class="min-w-0 sm:max-w-sm sm:flex-1">
                                    <label>
                                        Rol de {{ member.name }}
                                        <select v-model="roleDrafts[member.id]">
                                            <option
                                                v-for="option in props.role_options"
                                                :key="option.value"
                                                :value="option.value"
                                            >
                                                {{ option.label }}
                                            </option>
                                        </select>
                                    </label>
                                    <p class="hint mt-1">
                                        {{
                                            roleDescription(
                                                roleDrafts[member.id] ??
                                                    member.role,
                                            )
                                        }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    :disabled="
                                        roleDrafts[member.id] === member.role
                                    "
                                    class="sm:shrink-0"
                                    :class="panelButton.dark"
                                    @click="updateRole(member)"
                                >
                                    Guardar rol
                                </button>
                            </div>

                            <div
                                class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div class="min-w-0">
                                    <p class="group-label">
                                        ¿No le llegó el correo para entrar?
                                    </p>
                                    <p class="hint">
                                        Se lo enviamos otra vez a
                                        {{ member.email }}.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="sm:shrink-0"
                                    :class="panelButton.secondary"
                                    @click="resendAccess(member)"
                                >
                                    <KeyRound
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    Reenviar acceso
                                </button>
                            </div>

                            <div
                                v-if="confirmingId !== member.id"
                                class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div class="min-w-0">
                                    <p class="group-label">
                                        {{
                                            member.active
                                                ? 'Quitarle la entrada'
                                                : 'Devolverle la entrada'
                                        }}
                                    </p>
                                    <p class="hint">
                                        {{
                                            member.active
                                                ? 'Ya no podrá entrar a LAUDA con esta empresa. Puedes volver a activarlo cuando quieras.'
                                                : 'Podrá entrar otra vez a LAUDA con esta empresa.'
                                        }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="sm:shrink-0"
                                    :class="panelButton.secondary"
                                    @click="toggleActive(member)"
                                >
                                    <UserX
                                        v-if="member.active"
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    <RefreshCw
                                        v-else
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    {{
                                        member.active ? 'Desactivar' : 'Activar'
                                    }}
                                </button>
                            </div>

                            <div
                                v-else
                                role="alert"
                                class="my-4 flex flex-col gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900/60 dark:bg-amber-950/30"
                            >
                                <p
                                    class="text-[15px] leading-6 text-slate-900 dark:text-slate-100"
                                >
                                    {{ member.name }} ya no podrá entrar a LAUDA
                                    con esta empresa. Puedes volver a activarlo
                                    cuando quieras.
                                </p>
                                <div
                                    class="flex flex-col gap-2 sm:shrink-0 sm:flex-row"
                                >
                                    <button
                                        type="button"
                                        :class="panelButton.dark"
                                        @click="toggleActive(member)"
                                    >
                                        Sí, desactivar
                                    </button>
                                    <button
                                        type="button"
                                        :class="portalButton.link"
                                        @click="confirmingId = null"
                                    >
                                        Cancelar
                                    </button>
                                </div>
                            </div>
                        </div>
                    </li>
                </ul>
            </PortalSection>
        </PortalPage>
    </AppLayout>
</template>
