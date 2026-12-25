import { Map as MapLibre, Marker, NavigationControl, Popup } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';

export { Marker, Popup };

const GAZA_STRIP = [
    [34.15, 31.18], // Southwest (Rafah border)
    [34.60, 31.62], // Northeast (Beit Hanoun)
];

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
    });

    map.addControl(new NavigationControl({ showCompass: false }), 'top-left');

    return map;
}
