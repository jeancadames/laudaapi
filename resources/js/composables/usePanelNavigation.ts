/**
 * Navegación de los paneles compartida entre el menú lateral, las pestañas
 * de cada área y la barra inferior del móvil.
 *
 * `AppSidebar` resuelve qué páginas ve la persona y las publica aquí ya
 * agrupadas en áreas; los demás componentes solo las leen. Así hay una sola
 * fuente y el menú, las pestañas y la barra nunca se contradicen.
 */
import { usePage } from '@inertiajs/vue3';
import { computed, shallowRef } from 'vue';
import { locatePanel, type PanelArea, type PanelLane } from '@/lib/panelAreas';

const lane = shallowRef<PanelLane | null>(null);
const areas = shallowRef<PanelArea[]>([]);

export function publishPanelNavigation(
    nextLane: PanelLane,
    nextAreas: PanelArea[],
): void {
    lane.value = nextLane;
    areas.value = nextAreas;
}

export function usePanelNavigation() {
    const page = usePage();

    const path = computed(() => {
        try {
            return new URL(page.url, window.location.origin).pathname;
        } catch {
            return page.url;
        }
    });

    const location = computed(() => locatePanel(areas.value, path.value));

    return {
        lane,
        areas,
        path,
        /** Áreas del cuerpo del menú (sin las del pie). */
        mainAreas: computed(() => areas.value.filter((area) => !area.footer)),
        footerAreas: computed(() => areas.value.filter((area) => area.footer)),
        activeArea: computed(() => location.value.area),
        activeTab: computed(() => location.value.tab),
    };
}
