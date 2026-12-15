// ============================================================================
// inicio/inicio.js -  Entrada a DivaSOFT 2.0 (login.php, #076).
// Slider de la portada (cambia cada 6 segundos, como divaflor.com), tarjeta de
// ingreso (se abre con INGRESAR o Enter; se cierra con la X, Esc o un clic
// afuera), ver u ocultar la contrasena y aviso de Bloq Mayus.
// login.php decide si la tarjeta empieza abierta (clase con-ingreso), si
// muestra el error de clave (clase con-error) y con que foto empieza.
// ============================================================================
(function() {
    var inicio = document.getElementById("id_inicio");
    var slides = inicio.querySelectorAll(".slide");
    var puntos = document.getElementById("id_puntos");
    var tarjeta = document.getElementById("id_tarjeta");
    var usuario = document.getElementById("id_usuario");
    var clave = document.getElementById("id_clave");
    var boton_entrar = document.getElementById("id_boton_entrar");
    var actual = 0;
    var temporizador = null;

    // Slider.
    for (var i = 1; i <= slides.length; i++) {
        var punto = document.createElement("button");
        punto.type = "button";
        punto.setAttribute("aria-label", "Imagen " + i);
        punto.onclick = (function(n) { return function() { mostrar(n);
                reiniciar(); }; })(i - 1);
        puntos.appendChild(punto);
    }

    function mostrar(n) {
        actual = (n + slides.length) % slides.length;
        for (var j = 1; j <= slides.length; j++) {
            slides[j - 1].classList.toggle("activo", j - 1 == actual);
            puntos.children[j - 1].classList.toggle("activo", j - 1 == actual);
        }
    }

    function reiniciar() {
        clearInterval(temporizador);
        temporizador = setInterval(function() { mostrar(actual + 1); }, 6000);
    }
    // Empieza en la foto que marco login.php (la del ultimo ingreso).
    for (var k = 1; k <= slides.length; k++) {
        if (slides[k - 1].classList.contains("activo"))
            actual = k - 1;
    }
    mostrar(actual);
    reiniciar();

    // Abrir y cerrar la tarjeta de ingreso.
    function enfocar() {
        setTimeout(function() {
            (usuario.value == "" ? usuario : clave).focus(); }, 350);
    }

    function abrir() {
        inicio.classList.add("con-ingreso");
        enfocar();
    }

    function cerrar() {
        inicio.classList.remove("con-ingreso");
        tarjeta.classList.remove("con-error");
    }
    document.getElementById("id_boton_ingresar").onclick = abrir;
    document.getElementById("id_cerrar").onclick = cerrar;
    document.getElementById("id_panel_ingreso").addEventListener("mousedown", function(e) {
        if (e.target === this)
            cerrar();
    });
    document.addEventListener("keydown", function(e) {
        var abierto = inicio.classList.contains("con-ingreso");
        if (e.key == "Escape" && abierto)
            cerrar();
        if (e.key == "Enter" && !abierto) {
            e.preventDefault();
            abrir();
        }
    });

    // Ver u ocultar la contrasena, y aviso de Bloq Mayus.
    document.getElementById("id_ver_clave").onclick = function() {
        var ver = (clave.type == "password");
        clave.type = ver ? "text" : "password";
        this.setAttribute("aria-label", ver ? "Ocultar contraseña" : "Mostrar contraseña");
        clave.focus();
    };

    function revisar_mayusculas(e) {
        if (e.getModifierState)
            document.getElementById("id_aviso_mayus").style.display = e.getModifierState("CapsLock") ? "block" : "none";
    }
    clave.addEventListener("keyup", revisar_mayusculas);
    clave.addEventListener("keydown", revisar_mayusculas);

    // Al enviar: boton en espera mientras carga home.php. La foto en pantalla
    // queda en la cookie divasoft_slide (12 meses): home.php la usa de fondo y
    // login.php vuelve con ella (#076 complemento 1).
    tarjeta.addEventListener("submit", function() {
        document.cookie = "divasoft_slide=" + (actual + 1) + "; max-age=31536000; SameSite=Lax";
        boton_entrar.disabled = true;
        boton_entrar.textContent = "Ingresando…";
    });
    // Si el navegador vuelve a esta pagina con "atras", el boton queda normal.
    window.addEventListener("pageshow", function() {
        boton_entrar.disabled = false;
        boton_entrar.textContent = "Ingresar";
    });

    // Tarjeta abierta desde PHP (login.php?login=1 o ?error=1).
    if (inicio.classList.contains("con-ingreso"))
        enfocar();
    if (tarjeta.classList.contains("con-error"))
        setTimeout(function() { tarjeta.classList.add("sacudir"); }, 600);
})();