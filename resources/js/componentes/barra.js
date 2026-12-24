// Barra do celular: encolhe de 64 para 50 px quando a página rola mais de 8 px (HU-04).
export default () => ({
    init() {
        const barra = this.$el;
        this.ajustar = () => barra.classList.toggle('barra-inferior--encolhida', window.scrollY > 8);
        this.ajustar();
        window.addEventListener('scroll', this.ajustar, { passive: true });
    },

    destroy() {
        window.removeEventListener('scroll', this.ajustar);
    },
});
