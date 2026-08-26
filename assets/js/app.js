/**
 * ============================================================================
 * RIESGOS CERO - CORE JAVASCRIPT (LOGIN Y ENRUTADOR MÁSTER)
 * ============================================================================
 */

document.addEventListener('DOMContentLoaded', () => {
    verificarSesionActiva();
});

// Función que revisa si ya tienes sesión y te manda a tu panel correcto
function verificarSesionActiva() {
    const rol = localStorage.getItem('usuario_rol');
    if (!rol) return; // Si no hay sesión, se queda en la pantalla de Login

    // Todo pasa por app.html (el "cascarón"): la dirección del navegador
    // se queda fija ahí sin importar a qué panel entres — app.html es
    // quien decide, por dentro, cuál dashboard cargar según tu rol.
    window.location.replace('./app.html');
}

// Función para procesar el Login
async function solicitarRecuperacion() {
    const email = document.getElementById('login-email').value.trim();
    const mensajeTexto = document.getElementById('mensaje-login');

    if (!email) {
        mensajeTexto.innerText = "Escribe tu correo arriba y da clic de nuevo.";
        mensajeTexto.style.color = "#1e3a8a";
        return;
    }

    mensajeTexto.innerText = "Enviando enlace de recuperación...";
    mensajeTexto.style.color = "#1e3a8a";

    try {
        const res = await fetch('api/solicitar_reset.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email: email })
        });
        const data = await res.json();
        mensajeTexto.innerText = data.mensaje;
        mensajeTexto.style.color = data.error ? 'red' : '#10b981';
    } catch (e) {
        mensajeTexto.innerText = "Error de red. Intenta de nuevo.";
        mensajeTexto.style.color = "red";
    }
}

async function ejecutarLogin() {
    const emailInput = document.getElementById('login-email').value.trim();
    const passwordInput = document.getElementById('login-pass').value.trim();
    const btn = document.getElementById('btn-login');
    const mensajeTexto = document.getElementById('mensaje-login');

    if (!emailInput || !passwordInput) {
        mensajeTexto.innerText = "Llena todos los campos."; 
        mensajeTexto.style.color = "red"; 
        return;
    }

    const txtOriginal = btn.innerHTML;
    btn.disabled = true; 
    btn.innerHTML = 'Validando...';
    mensajeTexto.innerText = "Conectando con el servidor..."; 
    mensajeTexto.style.color = "#1e3a8a";

    try {
        // Asegúrate de que la ruta apunte correctamente a tu carpeta api
        const respuesta = await fetch(`api/login.php`, {
            method: "POST", 
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ email: emailInput, password: passwordInput })
        });
        
        const resultado = await respuesta.json();

        if (resultado.error) {
            mensajeTexto.innerText = resultado.mensaje; 
            mensajeTexto.style.color = "red";
            btn.disabled = false; 
            btn.innerHTML = txtOriginal;
        } else {
            mensajeTexto.innerText = "¡Acceso correcto!"; 
            mensajeTexto.style.color = "#10b981";

            // Guardar datos en la memoria del navegador
            localStorage.clear();
            localStorage.setItem("usuario_id", resultado.usuario.id);
            localStorage.setItem("taller_id", resultado.usuario.taller_id || 1);
            localStorage.setItem("empresa_id", resultado.usuario.empresa_id || 0);
            localStorage.setItem("usuario_nombre", resultado.usuario.nombre);
            localStorage.setItem("usuario_rol", resultado.usuario.rol);

            // Redirigir según el rol
            setTimeout(() => { verificarSesionActiva(); }, 500);
        }
    } catch (error) {
        mensajeTexto.innerText = "Error de red. Revisa tu conexión.";
        mensajeTexto.style.color = "red"; 
        btn.disabled = false; 
        btn.innerHTML = txtOriginal;
    }
}