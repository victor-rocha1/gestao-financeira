// Modal: abre o <dialog> indicado em data-modal e fecha pelo botão ou por clique fora.
// Alpine CSP: só nomes registrados, nada de expressão no HTML.
export default () => ({
    abrir() {
        document.getElementById(this.$el.dataset.modal)?.showModal();
    },
    fechar() {
        this.$el.closest('dialog')?.close();
    },
    fecharFora(evento) {
        if (evento.target === this.$el) {
            this.$el.close();
        }
    },
});
