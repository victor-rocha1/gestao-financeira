// Aviso: some sozinho depois de data-duracao milissegundos (0 = só ao fechar).
export default () => ({
    init() {
        const duracao = Number(this.$el.dataset.duracao);
        if (duracao > 0) {
            setTimeout(() => this.fechar(), duracao);
        }
    },
    fechar() {
        this.$root.classList.add('aviso--saindo');
        const sair = () => this.$root.remove();
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            sair();
        } else {
            this.$root.addEventListener('animationend', sair, { once: true });
        }
    },
});
