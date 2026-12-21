import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

/**
 * Draws every [data-map] element: one marker per item of the list it names,
 * each item's [data-popup] content (rendered and escaped by the server)
 * cloned into the marker's popup. The script never builds HTML from strings.
 */
export function drawMaps(root = document) {
    root.querySelectorAll('[data-map]').forEach((element) => {
        if (element.dataset.mapReady !== undefined) {
            return;
        }

        element.dataset.mapReady = '';
        drawMap(element);
    });
}

function drawMap(element) {
    const center = [Number(element.dataset.lat), Number(element.dataset.lng)];
    const zoom = Number(element.dataset.zoom);
    const maxZoom = Number(element.dataset.maxZoom) || 18;
    const map = L.map(element, { scrollWheelZoom: false, maxZoom });

    if (element.dataset.tileUrl) {
        L.tileLayer(element.dataset.tileUrl, { maxZoom, attribution: element.dataset.attribution }).addTo(map);
    }

    const list = document.getElementById(element.dataset.list);
    const items = list ? Array.from(list.querySelectorAll('[data-marker][data-lat][data-lng]')) : [];
    const points = [];

    items.forEach((item) => {
        const point = [Number(item.dataset.lat), Number(item.dataset.lng)];

        if (!Number.isFinite(point[0]) || !Number.isFinite(point[1])) {
            return;
        }

        const marker = L.marker(point, {
            icon: L.divIcon({ className: 'lec-marker', iconSize: [22, 22], iconAnchor: [11, 11], popupAnchor: [0, -10] }),
            title: item.dataset.title || '',
            alt: item.dataset.title || '',
            keyboard: true,
        }).addTo(map);

        const popup = item.querySelector('[data-popup]');

        if (popup) {
            const content = document.createElement('div');
            content.className = 'lec-popup';
            Array.from(popup.childNodes).forEach((node) => content.appendChild(node.cloneNode(true)));
            marker.bindPopup(content, { maxWidth: 280 });
        }

        points.push(point);
    });

    if (points.length >= 2) {
        map.fitBounds(L.latLngBounds(points), { padding: [32, 32], maxZoom: 17 });
    } else {
        map.setView(points[0] ?? center, zoom);
    }
}
