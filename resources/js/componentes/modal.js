// Modal: abre o <dialog> indicado em data-modal e fecha pelo botão ou por clique fora.
// Alpine CSP: só nomes registrados, nada de expressão no HTML.
export default () => ({
    init() {
        // Ao sair da página, fecha: o Voltar do navegador pode trazê-la do cache com o popup aberto.
        if (this.$el instanceof HTMLDialogElement) {
            const dialogo = this.$el;
            this.aoSair = () => dialogo.close();
            window.addEventListener('pagehide', this.aoSair);
            // O formulário dele voltou com erro: abre de novo, com o que foi digitado.
            if (dialogo.hasAttribute('data-abrir')) {
                dialogo.showModal();
            }
        }
    },

    destroy() {
        window.removeEventListener('pagehide', this.aoSair);
    },

    abrir(evento) {
        // Num link (a bolinha do perfil), Ctrl, Cmd ou Shift + clique seguem o endereço, sem popup.
        if (evento && (evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.button > 0)) {
            return;
        }
        evento?.preventDefault();
        document.getElementById(this.$root.dataset.modal)?.showModal();
    },
    fechar() {
        this.$root.closest('dialog')?.close();
    },
    fecharFora(evento) {
        if (evento.target === this.$root) {
            this.$root.close();
        }
    },
});
