// Todo campo de dinheiro (inputmode="decimal") se digita do mesmo jeito: só os números, e a
// vírgula e os pontos se ajeitam. Sem isto, apagar um zero de "1.000,00" deixava "1.00,00", que
// o servidor recusa. Os campos com x-on:input já têm a máscara do componente deles.
// Ao entrar no campo, o valor fica selecionado: digitar já troca o que estava cadastrado.
import { formatarValor } from './formulario-gasto.js';

const CAMPO = 'input[inputmode="decimal"]';

export function mascarar(evento) {
    // Zero vale (juros, a aplicação perdeu tudo). Ao apagar, o campo fica vazio.
    const digitado = evento.target.value;
    const zero = /\d/.test(digitado) && !/[1-9]/.test(digitado) && !String(evento.inputType).startsWith('delete');
    evento.target.value = zero ? '0,00' : formatarValor(digitado);
}

export default function camposDeValor() {
    // Na captura, antes de o formulário ler o valor para as contas dele.
    document.addEventListener('input', (evento) => {
        if (evento.target.matches?.(CAMPO) && !evento.target.hasAttribute('x-on:input')) {
            mascarar(evento);
        }
    }, true);
    document.addEventListener('focusin', (evento) => {
        if (evento.target.matches?.(CAMPO)) {
            // Depois do clique, que põe o cursor onde tocou.
            requestAnimationFrame(() => evento.target.select());
        }
    });
}
