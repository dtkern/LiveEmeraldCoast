import L from './leaflet.js';
import 'leaflet.markercluster';
import 'leaflet/dist/leaflet.css';
import 'leaflet.markercluster/dist/MarkerCluster.css';

/**
 * Draws every [data-map] element: one marker per item of the list it names,
 * each item's [data-popup] content (rendered and escaped by the server)
 * cloned into the marker's popup. Every marker sits on its own point;
 * markers that would touch merge into a numbered cluster that zooms in when
 * tapped (or fans out at max zoom). Nothing animates when the visitor asks
 * for reduced motion. The script never builds HTML from strings.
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
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const map = L.map(element, { scrollWheelZoom: false, maxZoom, zoomAnimation: !still, fadeAnimation: !still, markerZoomAnimation: !still });

    if (element.dataset.tileUrl) {
        L.tileLayer(element.dataset.tileUrl, { maxZoom, attribution: element.dataset.attribution }).addTo(map);
    }

    const noun = element.dataset.clusterNoun || 'places';
    const cluster = L.markerClusterGroup({
        maxClusterRadius: CLUSTER_RADIUS,
        showCoverageOnHover: false,
        zoomToBoundsOnClick: true,
        spiderfyOnMaxZoom: true,
        animate: !still,
        iconCreateFunction: (group) => clusterIcon(group, noun),
    });
    const list = document.getElementById(element.dataset.list);
    const items = list ? Array.from(list.querySelectorAll('[data-marker][data-lat][data-lng]')) : [];
    const points = [];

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
        });

        const popup = item.querySelector('[data-popup]');

        if (popup) {
            const content = document.createElement('div');
            content.className = 'lec-popup';
            Array.from(popup.childNodes).forEach((node) => content.appendChild(node.cloneNode(true)));
            marker.bindPopup(content, { maxWidth: 280 });
        }

        points.push(point);
        cluster.addLayer(marker);
    });

    map.addLayer(cluster);
    keepFocusInMap(map, cluster, element, !still);

    if (points.length >= 2) {
        map.fitBounds(L.latLngBounds(points), { padding: [32, 32], maxZoom: 17 });
    } else {
        map.setView(points[0] ?? center, zoom);
    }
}

/**
 * A cluster opened from the keyboard is removed as the map zooms in, which
 * would drop focus to the page. Once the new targets are drawn (or the
 * cluster fans out), focus moves to the first of the opened cluster's own
 * pins or smaller clusters whose center is inside the map.
 */
function keepFocusInMap(map, cluster, element, animated) {
    let opened = null;
    let timer = 0;

    cluster.on('clusterkeypress', (event) => {
        if (event.originalEvent?.keyCode === 13) {
            opened = event.layer;
            window.clearTimeout(timer);
            timer = window.setTimeout(() => { opened = null; }, 3000);
        }
    });

    const focusInside = () => {
        if (!opened) {
            return;
        }

        const frame = element.getBoundingClientRect();
        const shown = new Set(opened.getAllChildMarkers().map((marker) => cluster.getVisibleParent(marker)));
        shown.delete(opened);
        const targets = Array.from(shown, (layer) => layer?.getElement()).filter(Boolean);
        const target = Array.from(element.querySelectorAll('.lec-marker, .lec-cluster')).find((candidate) => {
            if (!targets.includes(candidate)) {
                return false;
            }
            const box = candidate.getBoundingClientRect();
            const x = box.left + box.width / 2;
            const y = box.top + box.height / 2;

            return x >= frame.left && y >= frame.top && x <= frame.right && y <= frame.bottom;
        });

        if (target) {
            opened = null;
            window.clearTimeout(timer);
            target.focus({ preventScroll: true });
        }
    };

    // Animated, the new pins are drawn when the cluster's animation ends; still, when the map stops.
    if (animated) {
        cluster.on('animationend', () => window.requestAnimationFrame(focusInside));
    } else {
        map.on('moveend', () => window.requestAnimationFrame(focusInside));
    }
    cluster.on('spiderfied', () => window.requestAnimationFrame(focusInside));
}

/** Cluster circles are 32 px. */
const CLUSTER_SIZE = 32;

/**
 * How close (in px) markers merge. A cluster sits at its markers' center, so
 * this is a little more than the circle, which keeps no two targets touching.
 */
const CLUSTER_RADIUS = 40;

/**
 * A cluster's circle: its count, and the name a screen reader and a hover
 * give it, "{count} {noun} here. Zoom in."
 */
function clusterIcon(group, noun) {
    const count = group.getChildCount();
    const label = `${count} ${noun} here. Zoom in.`;
    const icon = L.divIcon({ className: 'lec-cluster', html: '', iconSize: [CLUSTER_SIZE, CLUSTER_SIZE] });
    const create = icon.createIcon.bind(icon);

    icon.createIcon = (old) => {
        const element = create(old);
        element.textContent = String(count);
        element.setAttribute('aria-label', label);
        element.title = label;

        return element;
    };

    return icon;
}
