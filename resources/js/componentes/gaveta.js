// Gaveta: o <dialog> vem aberto do servidor; aqui vira modal (foco preso). Esc, o Fechar e o
// clique fora levam para a tela de baixo. Alpine CSP: só nomes registrados.
import { ir } from '../navegacao.js';

export default () => ({
    init() {
        const dialogo = this.$el;
        if (dialogo.open && !dialogo.matches(':modal')) {
            dialogo.close();
            dialogo.showModal();
        }
    },
    fechar(evento) {
        evento.preventDefault();
        ir(this.$root.dataset.fechar);
    },
    fecharFora(evento) {
        if (evento.target === this.$root) {
            ir(this.$root.dataset.fechar);
        }
    },
});
