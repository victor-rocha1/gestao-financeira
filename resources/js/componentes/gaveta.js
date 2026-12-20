// Gaveta: o <dialog> vem aberto do servidor; aqui vira modal (foco preso). Esc, o Fechar e o
// clique fora levam para a tela de baixo. Alpine CSP: só nomes registrados.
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
        window.location.assign(this.$el.dataset.fechar);
    },
    fecharFora(evento) {
        if (evento.target === this.$el) {
            window.location.assign(this.$el.dataset.fechar);
        }
    },
});
