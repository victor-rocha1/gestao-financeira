// Versão do Alpine que funciona com política de conteúdo restrita (sem eval).
import Alpine from '@alpinejs/csp';
import aviso from './componentes/aviso.js';
import barra from './componentes/barra.js';
import modal from './componentes/modal.js';

Alpine.data('aviso', aviso);
Alpine.data('barra', barra);
Alpine.data('modal', modal);

window.Alpine = Alpine;
Alpine.start();
