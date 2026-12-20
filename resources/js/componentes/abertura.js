// Abertura (HU-14): a máscara "1.234,56" nos campos de saldo. Alpine CSP: só nomes registrados.
import { formatarValor } from './formulario-gasto.js';

export default () => ({
    mascararValor(evento) {
        evento.target.value = formatarValor(evento.target.value);
    },
});
