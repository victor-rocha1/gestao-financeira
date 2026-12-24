// Formulário de conta (HU-07): mostra só o campo do tipo escolhido (banco ou onde o dinheiro
// da pessoa fica). Alpine CSP: só nomes registrados, nada de expressão no HTML.
export default () => ({
    tipo: '',
    init() {
        const campo = this.$el.querySelector('[name="tipo"]:checked');
        this.tipo = campo ? campo.value : '';
    },
    trocarTipo(evento) {
        this.tipo = evento.target.value;
    },
    get ehBanco() {
        return this.tipo === 'banco';
    },
    get ehPessoa() {
        return this.tipo === 'pessoa';
    },
});
