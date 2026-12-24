import L from 'leaflet';

/**
 * Leaflet as the global `L`: leaflet.markercluster is a UMD build that
 * extends the global, so this module is imported before it.
 */
window.L = L;

export default L;
