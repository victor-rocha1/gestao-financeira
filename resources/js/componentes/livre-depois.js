// "Livre no caixa depois de salvar" no Lançar da empresa (HU-33; Figma: Co-vr-lanc-ar-entrada e
// Co-vr-lanc-ar-retirada). Alpine CSP: só nomes registrados. data-livre traz o livre de agora
// (centavos) e data-sinal diz se o valor soma (entrada, aporte) ou tira (gasto, retirada). Sem
// JavaScript, fica só o "Agora são", que vem pronto do servidor.
import { centavos, moeda } from './movimentar-conta.js';

export default () => ({
    init() {
        this.formulario = this.$root.closest('form');
        this.livre = Number(this.$root.dataset.livre || 0);
        this.sinal = Number(this.$root.dataset.sinal || -1);
        this.formulario?.addEventListener('input', () => this.atualizar());
        this.formulario?.addEventListener('change', () => this.atualizar());
        this.atualizar();
    },

    atualizar() {
        const depois = this.$root.querySelector('[data-depois]');
        if (!depois || !this.formulario) {
            return;
        }
        const valor = centavos(this.formulario.elements.namedItem('valor')?.value ?? '');
        if (valor === null || valor <= 0) {
            depois.hidden = true;

            return;
        }
        const total = this.livre + this.sinal * valor;
        depois.textContent = `${total < 0 ? '− ' : ''}R$ ${moeda(Math.abs(total))}`;
        depois.hidden = false;
    },
});
