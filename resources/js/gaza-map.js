import { LngLatBounds, Map as MapLibre, Marker, NavigationControl, Popup } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';

export { Marker, Popup };

const GAZA_STRIP = [
    [34.15, 31.18], // Southwest (Rafah border)
    [34.60, 31.62], // Northeast (Beit Hanoun)
];

const ARABIC = {
    'AttributionControl.ToggleAttribution': 'إظهار مصدر الخريطة أو إخفاؤه',
    'Map.Title': 'خريطة',
    'Marker.Title': 'علامة على الخريطة',
    'NavigationControl.ZoomIn': 'تكبير',
    'NavigationControl.ZoomOut': 'تصغير',
    'Popup.Close': 'إغلاق',
};

/**
 * The map that every page shows: pictures from OpenStreetMap, and nothing outside the Gaza Strip.
 */
export function gazaMap(container, center) {
    const map = new MapLibre({
        container,
        style: {
            version: 8,
            sources: {
                osm: {
                    type: 'raster',
                    tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
                    tileSize: 256,
                    attribution: '&copy; OpenStreetMap Contributors',
                },
            },
            layers: [{ id: 'osm-tiles', type: 'raster', source: 'osm', minzoom: 0, maxzoom: 19 }],
        },
        center,
        zoom: 10.5,
        maxBounds: GAZA_STRIP,
        locale: ARABIC,
    });

    map.addControl(new NavigationControl({ showCompass: false }), 'top-left');

    return map;
}

/**
 * Moves the map so that every one of these places is in view.
 */
export function showAll(map, places) {
    if (places.length === 0) return;

    const bounds = places.reduce((all, { lng, lat }) => all.extend([lng, lat]), new LngLatBounds());

    map.fitBounds(bounds, { padding: 40, maxZoom: 13, animate: false });
}
