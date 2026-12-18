// Barra do celular: encolhe de 64 para 50 px quando a página rola mais de 8 px (HU-04).
export default () => ({
    init() {
        const ajustar = () => this.$el.classList.toggle('barra-inferior--encolhida', window.scrollY > 8);
        ajustar();
        window.addEventListener('scroll', ajustar, { passive: true });
    },
});
