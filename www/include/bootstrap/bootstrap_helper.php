<?php
//FECHA                    DEVELOPER                  INCIDENTE
//2026-11-16               Moises Gamez               INC-20261116 Desarrollar pantallas y logica de DEDUCIBLES

function bootstrap_component($component, $tipo, $mensaje)
{
    $componentes = [
        'alert' => 'alert',
        'badge' => 'badge'
    ];

    $tipos = [
        'primary',
        'secondary',
        'success',
        'danger',
        'warning',
        'info',
        'light',
        'dark'
    ];

    $component = $componentes[$component] ?? 'alert';
    $tipo = in_array($tipo, $tipos, true) ? $tipo : 'dark';

    $tag = ($component === 'badge') ? 'span' : 'div';

    $role = ($component === 'alert') ? ' role="alert"' : '';

    return sprintf(
        '<%1$s class="%2$s %2$s-%3$s"%4$s>%5$s</%1$s>',
        $tag,
        $component,
        $tipo,
        $role,
        $mensaje
    );
}

?>