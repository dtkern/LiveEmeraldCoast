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
    const markers = [];

    items.forEach((item) => {
        const point = [Number(item.dataset.lat), Number(item.dataset.lng)];

        if (!Number.isFinite(point[0]) || !Number.isFinite(point[1])) {
            return;
        }

        const marker = L.marker(point, {
            icon: L.divIcon({ className: 'lec-marker', iconSize: [24, 24], iconAnchor: [12, 12], popupAnchor: [0, -11] }),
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
        markers.push(marker);
    });

    map.on('zoomend viewreset', () => spread(map, markers));

    if (points.length >= 2) {
        map.fitBounds(L.latLngBounds(points), { padding: [32, 32], maxZoom: 17 });
    } else {
        map.setView(points[0] ?? center, zoom);
    }

    spread(map, markers);
}

/** Markers are 24 px (WCAG 2.5.8); their centers keep at least this far apart. */
const MARKER_GAP = 25;

/**
 * Nudges markers that would overlap at this zoom apart (by their margins,
 * so each stays one marker, near its point and keyboard reachable): a few
 * passes push every overlapping pair apart along the axis they are already
 * furthest apart on; markers on the same point fan out by their order.
 * A popup follows its marker (Leaflet's default offset is 7 px down), so
 * it points at the marker that was tapped.
 */
function spread(map, markers) {
    const shown = markers.filter((marker) => marker.getElement());
    const at = shown.map((marker) => map.latLngToLayerPoint(marker.getLatLng()));
    const offset = shown.map(() => ({ x: 0, y: 0 }));

    for (let pass = 0; pass < 200; pass++) {
        let moved = false;

        for (let i = 0; i < shown.length; i++) {
            for (let j = i + 1; j < shown.length; j++) {
                let dx = at[j].x + offset[j].x - (at[i].x + offset[i].x);
                let dy = at[j].y + offset[j].y - (at[i].y + offset[i].y);

                if (Math.abs(dx) >= MARKER_GAP || Math.abs(dy) >= MARKER_GAP) {
                    continue;
                }

                if (dx === 0 && dy === 0) {
                    dx = Math.cos(j);
                    dy = Math.sin(j);
                }

                if (Math.abs(dx) >= Math.abs(dy)) {
                    const push = (MARKER_GAP - Math.abs(dx)) / 2 * Math.sign(dx);
                    offset[i].x -= push;
                    offset[j].x += push;
                } else {
                    const push = (MARKER_GAP - Math.abs(dy)) / 2 * Math.sign(dy);
                    offset[i].y -= push;
                    offset[j].y += push;
                }

                moved = true;
            }
        }

        if (!moved) {
            break;
        }
    }

    shown.forEach((marker, index) => {
        const x = Math.round(offset[index].x);
        const y = Math.round(offset[index].y);
        const icon = marker.getElement();
        icon.style.marginLeft = `${x - 12}px`;
        icon.style.marginTop = `${y - 12}px`;

        const popup = marker.getPopup();

        if (popup) {
            popup.options.offset = L.point(x, y + 7);

            if (popup.isOpen()) {
                popup.update();
            }
        }
    });
}
