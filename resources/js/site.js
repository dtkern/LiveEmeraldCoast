import Alpine from 'alpinejs';

window.Alpine = Alpine;
Alpine.start();

if (document.querySelector('[data-map]')) {
    import('./map.js').then(({ drawMaps }) => drawMaps());
}
