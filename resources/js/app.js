// Versão do Alpine que funciona com política de conteúdo restrita (sem eval).
import Alpine from '@alpinejs/csp';
import abertura from './componentes/abertura.js';
import atualizarSaldo from './componentes/atualizar-saldo.js';
import aviso from './componentes/aviso.js';
import barra from './componentes/barra.js';
import camposDeValor from './componentes/campo-de-valor.js';
import formularioConta from './componentes/formulario-conta.js';
import filtros from './componentes/filtros.js';
import formularioGasto from './componentes/formulario-gasto.js';
import gaveta from './componentes/gaveta.js';
import livreDepois from './componentes/livre-depois.js';
import movimentarConta from './componentes/movimentar-conta.js';
import modal from './componentes/modal.js';
import navegacao from './navegacao.js';

Alpine.data('abertura', abertura);
Alpine.data('atualizarSaldo', atualizarSaldo);
Alpine.data('aviso', aviso);
Alpine.data('barra', barra);
Alpine.data('formularioConta', formularioConta);
Alpine.data('filtros', filtros);
Alpine.data('formularioGasto', formularioGasto);
Alpine.data('gaveta', gaveta);
Alpine.data('livreDepois', livreDepois);
Alpine.data('movimentarConta', movimentarConta);
Alpine.data('modal', modal);

camposDeValor();
window.Alpine = Alpine;
Alpine.start();
navegacao();
