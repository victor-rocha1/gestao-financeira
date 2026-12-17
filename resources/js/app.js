// Versão do Alpine que funciona com política de conteúdo restrita (sem eval).
import Alpine from '@alpinejs/csp';

window.Alpine = Alpine;
Alpine.start();
