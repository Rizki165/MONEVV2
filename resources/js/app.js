import Alpine from 'alpinejs';
import registerComponents from './components';
import exportExcel from './excel';

window.Alpine = Alpine;
window.exportExcel = exportExcel;

registerComponents(Alpine);

Alpine.start();
