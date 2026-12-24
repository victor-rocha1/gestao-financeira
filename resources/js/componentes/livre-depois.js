// "Livre depois de salvar" no Lançar dos dois perfis (HU-33 e HU-35; Figma: Co-vr-lanc-ar-entrada,
// Co-vr-lanc-ar-retirada e Co-lanc-ar-despesa). Alpine CSP: só nomes registrados. data-livre traz
// o livre de agora (centavos) e data-sinal diz se o valor soma (entrada, aporte) ou tira (gasto,
// retirada). A compra parcelada no cartão tira só a primeira parcela, a da fatura em curso (as
// outras vão para o "Já comprometido nos próximos meses"). É uma prévia: a compra com data antiga, cujas
// parcelas já caíram em faturas fechadas, e o pagamento de uma conta já prevista (que não muda o
// livre) mudam diferente depois de salvar. Sem JavaScript, fica só o "Agora são".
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
        let valor = centavos(this.formulario.elements.namedItem('valor')?.value ?? '');
        if (valor === null || valor <= 0) {
            depois.hidden = true;

            return;
        }
        const noCartao = this.formulario.querySelector('input[name="pagar_com"]:checked')?.value === 'cartao';
        const parcelas = Number(this.formulario.elements.namedItem('parcelas')?.value || 1);
        if (noCartao && parcelas > 1) {
            // A sobra dos centavos vai para as primeiras parcelas (Arquitetura, Cartões).
            valor = Math.floor(valor / parcelas) + (valor % parcelas > 0 ? 1 : 0);
        }
        const total = this.livre + this.sinal * valor;
        depois.textContent = `${total < 0 ? '− ' : ''}R$ ${moeda(Math.abs(total))}`;
        depois.hidden = false;
    },
});
