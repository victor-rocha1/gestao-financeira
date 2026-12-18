// Versão do Alpine que funciona com política de conteúdo restrita (sem eval).
import Alpine from '@alpinejs/csp';
import modal from './componentes/modal.js';

Alpine.data('modal', modal);

window.Alpine = Alpine;
Alpine.start();
