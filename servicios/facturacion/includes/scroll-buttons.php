<?php
// Botones flotantes (derecha) para ir al inicio y al final de la pagina.
// Se muestran solo en movil y tableta (<= 991.98px).
if (defined('TN_SCROLL_BUTTONS_INCLUDED')) {
    return;
}
define('TN_SCROLL_BUTTONS_INCLUDED', true);
?>
<style>
    .tn-scroll-buttons { display: none; }

    @media (max-width: 991.98px) {
        .tn-scroll-buttons {
            position: fixed;
            right: 14px;
            bottom: 96px;
            z-index: 1040;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .tn-scroll-buttons button {
            width: 46px;
            height: 46px;
            border-radius: 50%;
            border: none;
            background: var(--win-accent, #0078d4);
            color: #ffffff;
            font-size: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.35);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            -webkit-tap-highlight-color: transparent;
        }

        .tn-scroll-buttons button:hover,
        .tn-scroll-buttons button:active {
            transform: scale(1.08);
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.4);
        }
    }
</style>
<div class="tn-scroll-buttons" id="tn-scroll-buttons" role="group" aria-label="Navegacion rapida de pagina">
    <button type="button" class="tn-scroll-top" title="Ir al inicio de la pagina" aria-label="Ir al inicio de la pagina"
            onclick="window.scrollTo({top: 0, behavior: 'smooth'});">
        <i class="fas fa-arrow-up" aria-hidden="true"></i>
    </button>
    <button type="button" class="tn-scroll-bottom" title="Ir al final de la pagina" aria-label="Ir al final de la pagina"
            onclick="window.scrollTo({top: Math.max(document.body.scrollHeight, document.documentElement.scrollHeight), behavior: 'smooth'});">
        <i class="fas fa-arrow-down" aria-hidden="true"></i>
    </button>
</div>
