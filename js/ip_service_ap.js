(function () {
    const apiUrl = document.body ? document.body.dataset.apiService : '';
    if (!apiUrl) {
        return;
    }

    const alertBox = document.querySelector('.service-global-alert');
    const showMessage = (message, isError) => {
        if (!alertBox) {
            return;
        }
        alertBox.textContent = message;
        alertBox.classList.remove('d-none', 'alert-info', 'alert-success', 'alert-danger');
        alertBox.classList.add(isError ? 'alert-danger' : 'alert-success');
    };

    document.querySelectorAll('.btn-service-table[data-cartel-id]').forEach((button) => {
        button.addEventListener('click', async (event) => {
            if (!window.fetch) {
                return;
            }

            event.preventDefault();
            const nextValue = button.dataset.active === '1' ? '0' : '1';
            const form = new FormData();
            form.append('action', 'toggle_ip_service');
            form.append('cartel_id', button.dataset.cartelId || '');
            form.append('valor', nextValue);
            form.append('csrf_token', new URL(button.href).searchParams.get('service_token') || '');

            button.classList.add('disabled');
            try {
                const response = await fetch(apiUrl, { method: 'POST', body: form, credentials: 'same-origin' });
                const payload = await response.json();
                if (!payload.ok) {
                    showMessage(payload.error || 'No se pudo actualizar el servicio.', true);
                    button.classList.remove('disabled');
                    return;
                }
                showMessage('Servicio actualizado correctamente.', false);
                window.location.reload();
            } catch (error) {
                showMessage('Error de comunicacion con el servidor.', true);
                button.classList.remove('disabled');
            }
        });
    });
})();
