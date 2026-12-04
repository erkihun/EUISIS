// Read-only Leaflet map for a field work request: the planned destination
// with its check-in circle and every recorded check-in / check-out position.
// Loaded on demand like LocationMap, so Leaflet never weighs on other pages.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect, useRef, type JSX } from 'react';
import type { MapConfig } from './LocationMap';

export type MapPoint = { lat: number; lng: number };

export type RecordedPosition = MapPoint & {
    id: string;
    kind: 'field_check_in' | 'field_check_out';
    /** Shown in the pin's tooltip: who, which event, and when. */
    label: string;
    /** GPS accuracy, drawn as a faint circle so a wide reading is not mistaken for a point. */
    accuracy_m: number | null;
};

type Props = {
    config: MapConfig;
    destination: (MapPoint & { radius_m: number }) | null;
    destinationLabel: string;
    positions: RecordedPosition[];
    label: string;
};

/** A drawn pin (no image files to bundle); the colour tells destination from check-in from check-out. */
function pin(fill: string): L.DivIcon {
    return L.divIcon({
        className: 'fw-map-pin',
        html: `<svg viewBox="0 0 24 32" width="28" height="36" aria-hidden="true"><path d="M12 0C5.4 0 0 5.2 0 11.7 0 20.5 12 32 12 32s12-11.5 12-20.3C24 5.2 18.6 0 12 0z" style="fill:${fill}"/><circle cx="12" cy="11.5" r="4.5" fill="#fff"/></svg>`,
        iconSize: [28, 36],
        iconAnchor: [14, 36],
        tooltipAnchor: [0, -30],
    });
}

export const POSITION_COLOURS: Record<RecordedPosition['kind'], string> = {
    field_check_in: '#15803d',
    // Blue, because the brand colour of the destination pin is itself an orange.
    field_check_out: '#1d4ed8',
};

export default function RequestMap({ config, destination, destinationLabel, positions, label }: Props): JSX.Element {
    const box = useRef<HTMLDivElement>(null);
    const map = useRef<L.Map | null>(null);
    const layer = useRef<L.LayerGroup | null>(null);

    // Create the map once.
    useEffect(() => {
        if (!box.current || map.current) return;
        const instance = L.map(box.current, {
            center: [config.center.lat, config.center.lng],
            zoom: config.zoom,
            maxZoom: config.maxZoom,
            attributionControl: true,
        });
        L.tileLayer(config.tileUrl, { maxZoom: config.maxZoom, attribution: config.attribution }).addTo(instance);
        layer.current = L.layerGroup().addTo(instance);
        map.current = instance;

        const observer = new ResizeObserver(() => instance.invalidateSize());
        observer.observe(box.current);

        return () => {
            observer.disconnect();
            instance.remove();
            map.current = null;
            layer.current = null;
        };
    }, [config]);

    // Redraw the pins when the request changes, then frame everything drawn.
    useEffect(() => {
        const instance = map.current;
        const group = layer.current;
        if (!instance || !group) return;
        group.clearLayers();

        // SVG attributes do not read CSS variables: resolve the brand colour now.
        const brand = getComputedStyle(document.documentElement).getPropertyValue('--color-primary').trim() || '#122170';
        const bounds = L.latLngBounds([]);

        if (destination) {
            const at = L.latLng(destination.lat, destination.lng);
            L.marker(at, { icon: pin(brand), keyboard: true, title: destinationLabel, alt: destinationLabel }).bindTooltip(destinationLabel).addTo(group);
            if (destination.radius_m > 0) {
                const circle = L.circle(at, { radius: destination.radius_m, color: brand, fillColor: brand, weight: 2, fillOpacity: 0.12, interactive: false }).addTo(group);
                bounds.extend(circle.getBounds());
            }
            bounds.extend(at);
        }

        for (const position of positions) {
            const at = L.latLng(position.lat, position.lng);
            const colour = POSITION_COLOURS[position.kind];
            L.marker(at, { icon: pin(colour), keyboard: true, title: position.label, alt: position.label }).bindTooltip(position.label).addTo(group);
            if (position.accuracy_m && position.accuracy_m > 0) {
                L.circle(at, { radius: position.accuracy_m, color: colour, fillColor: colour, weight: 1, fillOpacity: 0.08, interactive: false }).addTo(group);
            }
            bounds.extend(at);
        }

        if (bounds.isValid()) instance.fitBounds(bounds, { padding: [32, 32], maxZoom: 17 });
    }, [destination?.lat, destination?.lng, destination?.radius_m, destinationLabel, positions]);

    return <div ref={box} role="application" aria-label={label} className="h-72 w-full overflow-hidden rounded-lg border border-(--app-border) sm:h-96" />;
}
