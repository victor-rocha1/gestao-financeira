// "Seguir o aparelho" (HU-37): liga o tema escuro quando o aparelho está no escuro, e acompanha a
// troca com a página aberta. Fora do Vite porque precisa rodar antes de a página ser desenhada.
(function () {
    var escuro = window.matchMedia('(prefers-color-scheme: dark)');
    var aplicar = function () {
        document.documentElement.dataset.tema = escuro.matches ? 'escuro' : 'sistema';
    };
    aplicar();
    escuro.addEventListener('change', aplicar);
})();
