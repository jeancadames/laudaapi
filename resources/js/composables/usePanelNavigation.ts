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

    /**
     * Pendientes por dirección de página. El servidor los envía solo a quien
     * administra; sin ese dato no hay insignias.
     */
    const pending = computed(
        () =>
            (page.props.panelPending as
                | Record<string, number>
                | null
                | undefined) ?? {},
    );
    const tabPending = (href: string): number => pending.value[href] ?? 0;
    const areaPending = (area: PanelArea): number =>
        area.tabs.reduce((sum, tab) => sum + tabPending(tab.href), 0);

    return {
        lane,
        areas,
        path,
        tabPending,
        areaPending,
        /** Áreas del cuerpo del menú (sin las del pie). */
        mainAreas: computed(() =>
            areas.value.filter((area) => !area.footer && !area.hidden),
        ),
        footerAreas: computed(() =>
            areas.value.filter((area) => area.footer && !area.hidden),
        ),
        activeArea: computed(() => location.value.area),
        activeTab: computed(() => location.value.tab),
    };
}
