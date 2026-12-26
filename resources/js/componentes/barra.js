// Barra do celular: encolhe de 64 para 50 px quando a página rola mais de 8 px (HU-04), some ao
// descer e volta ao subir. No começo e no fim da página ela sempre aparece.
const TOPO = 64;
const TREMIDA = 8;

export function escondida(estava, antes, agora, fim) {
    if (agora <= TOPO || agora >= fim - TREMIDA) {
        return false;
    }

    return Math.abs(agora - antes) <= TREMIDA ? estava : agora > antes;
}

export default () => ({
    init() {
        const barra = this.$el;
        let antes = window.scrollY;
        let sumiu = false;
        this.ajustar = () => {
            barra.classList.toggle('barra-inferior--encolhida', window.scrollY > 8);
            const agora = window.scrollY;
            sumiu = escondida(sumiu, antes, agora, document.documentElement.scrollHeight - window.innerHeight);
            barra.classList.toggle('barra-inferior--escondida', sumiu);
            // Rolagem devagar soma até passar da tremida.
            if (Math.abs(agora - antes) > TREMIDA) {
                antes = agora;
            }
        };
        this.ajustar();
        window.addEventListener('scroll', this.ajustar, { passive: true });
    },

    destroy() {
        window.removeEventListener('scroll', this.ajustar);
    },
});
