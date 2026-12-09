(() => {
    const form = document.querySelector('#cotizar-solicitud');
    if (!form) return;
    const dinero = cents => new Intl.NumberFormat('es-EC', {style: 'currency', currency: 'USD'}).format(cents / 100);
    const actualizar = () => {
        let total = 0;
        let completas = true;
        form.querySelectorAll('.cotizar-producto').forEach(producto => {
            const demanda = Number(producto.querySelector('[data-demanda]').value);
            const valida = Number.isInteger(demanda) && demanda > 0 && demanda <= 999999;
            const necesidad = valida ? Math.max(0, demanda + Number(producto.dataset.seguridad) - Number(producto.dataset.stock)) : 0;
            producto.querySelector('[data-necesidad]').textContent = valida ? necesidad : 'Revisa la cantidad';
            producto.querySelector('[data-cubierto]').hidden = !valida || necesidad > 0;
            let elegida = necesidad === 0 && valida;
            producto.querySelectorAll('[data-oferta]').forEach(oferta => {
                const insuficiente = Number(oferta.dataset.disponible) < necesidad;
                const radio = oferta.querySelector('input[type=radio]');
                radio.disabled = !valida || necesidad === 0 || insuficiente;
                oferta.querySelector('[data-insuficiente]').hidden = !insuficiente;
                const costo = necesidad * Number(oferta.dataset.unitario);
                oferta.querySelector('[data-total-oferta]').textContent = dinero(costo);
                oferta.classList.toggle('oferta-elegida', radio.checked && !radio.disabled);
                if (radio.checked && !radio.disabled) {total += costo; elegida = true;}
            });
            completas = completas && elegida;
        });
        document.querySelector('#resumen-cotizacion').textContent = completas ? 'Todas las necesidades tienen cobertura. Continúa para revisar el presupuesto.' : 'Selecciona una oferta suficiente para cada producto que necesita compra.';
        document.querySelector('#total-cotizacion').textContent = completas ? dinero(total) : 'Pendiente de completar';
    };
    form.addEventListener('input', actualizar);
    form.addEventListener('change', actualizar);
    actualizar();
})();
