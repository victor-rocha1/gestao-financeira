// Filtros por GET (HU-11): trocar um campo de escolha já filtra. A busca filtra com Enter ou
// pelo botão Filtrar, que também serve sem JavaScript.
export default () => ({
    enviar(evento) {
        if (evento.target.tagName === 'SELECT') {
            evento.target.form.requestSubmit();
        }
    },
});
