<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3'
import { onMounted, onUnmounted } from 'vue'
import Toaster from '@/components/ui/toast/Toaster.vue'
import { toast } from '@/components/ui/toast/use-toast'

type FlashPayload = {
    success?: unknown
    warning?: unknown
    error?: unknown
    info?: unknown
}

type FlashKind = 'success' | 'warning' | 'error' | 'info'

const page = usePage()

function message(value: unknown): string | null {
    if (typeof value !== 'string') return null

    const normalized = value.trim()

    return normalized !== '' ? normalized : null
}

/** Rastros de un fallo interno: nunca se le enseñan a la persona. */
const INTERNAL_DETAIL = /SQLSTATE|Integrity constraint|Connection:|Stack trace|Exception|vendor\/|\.php\b|\bSQL:/i

/**
 * Un aviso de error debe poder leerse. Si el servidor adjunta el detalle
 * técnico («No se pudo actualizar: SQLSTATE[23000]…»), se conserva la frase
 * inicial y el resto pasa a la consola, donde sirve a quien da soporte.
 */
function readable(text: string): string {
    if (!INTERNAL_DETAIL.test(text)) return text

    console.warn('[aviso del servidor]', text)

    const lead = text.split(':')[0].trim()
    const start = lead.length <= 60 && !INTERNAL_DETAIL.test(lead) ? `${lead}. ` : 'No se pudo completar. '

    return `${start}Inténtalo de nuevo; si sigue igual, escríbenos a soporte.`
}

function showFlash(raw: unknown): void {
    const flash = (raw ?? {}) as FlashPayload

    const candidates: Array<[FlashKind, string | null]> = [
        ['error', message(flash.error)],
        ['warning', message(flash.warning)],
        ['success', message(flash.success)],
        ['info', message(flash.info)],
    ]

    const current = candidates.find(([, value]) => value !== null)

    if (!current) return

    const [kind, description] = current

    const titles: Record<FlashKind, string> = {
        success: 'Listo',
        warning: 'Atención',
        error: 'No se pudo completar',
        info: 'Información',
    }

    const variants: Record<FlashKind, 'success' | 'warning' | 'destructive' | 'info'> = {
        success: 'success',
        warning: 'warning',
        error: 'destructive',
        info: 'info',
    }

    toast({
        title: titles[kind],
        description: description ? readable(description) : undefined,
        variant: variants[kind],
        duration: 5000,
    })
}

let removeSuccessListener: (() => void) | null = null

onMounted(() => {
    showFlash(page.props.flash)

    removeSuccessListener = router.on('success', (event) => {
        showFlash(event.detail.page.props.flash)
    })
})

onUnmounted(() => {
    removeSuccessListener?.()
    removeSuccessListener = null
})
</script>

<template>
    <Toaster />
</template>
