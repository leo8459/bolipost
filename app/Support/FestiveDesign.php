<?php

namespace App\Support;

use App\Models\AppSetting;
use Illuminate\Database\QueryException;

class FestiveDesign
{
    public const SETTING_KEY = 'designs.active';

    /** @return array<string, array{name: string, greeting: string, message: string, primary: string, accent: string, light: string}> */
    public static function themes(): array
    {
        return [
            'navidad' => self::theme('Navidad', '¡Feliz Navidad!',
                'Que cada envío acerque un poco más a quienes queremos.', '#08604d', '#ae233e', '#ffda87'),
            'anio-nuevo' => self::theme('Año Nuevo', '¡Feliz Año Nuevo!',
                'Nuevas rutas, nuevos destinos y un año de buenos deseos.', '#233e80', '#67399e', '#ffda82'),
            'estado-plurinacional' => self::theme('Día del Estado Plurinacional', 'Día del Estado Plurinacional',
                'Muchas voces, muchos caminos, una Bolivia.', '#185d49', '#ab2636', '#ffe085'),
            'alasitas' => self::theme('Alasitas', '¡Qué viva la Alasita!',
                'Pequeñas miniaturas para los sueños más grandes.', '#366437', '#9f4327', '#ffda81'),
            'carnaval' => self::theme('Carnaval', '¡Feliz Carnaval!',
                'Serpentinas, música y alegría de oriente a occidente.', '#742581', '#b02269', '#65eedc'),
            'carnaval-de-oruro' => self::theme('Carnaval de Oruro', '¡Viva el Carnaval de Oruro!',
                'Máscaras y bordados al ritmo de la Diablada.', '#862038', '#562865', '#ffda7e'),
            'dia-del-padre' => self::theme('Día del Padre', '¡Feliz día, papá!',
                'Un abrazo por cada camino que nos enseñaste a recorrer.', '#194e6e', '#824326', '#ffd48e'),
            'dia-del-mar' => self::theme('Día del Mar', 'Día del Mar',
                '23 de marzo · Memoria y homenaje a Eduardo Abaroa.', '#104d79', '#006573', '#99ecf5'),
            'semana-santa' => self::theme('Semana Santa', 'Semana Santa',
                'Un tiempo de paz, encuentro y reflexión en familia.', '#533975', '#7e3964', '#f8db9a'),
            'dia-del-nino' => self::theme('Día del Niño', '¡Feliz Día de la Niña y del Niño!',
                'Que la imaginación viaje a todos los rincones de Bolivia.', '#24569c', '#ab285c', '#ffdc77'),
            'dia-del-trabajo' => self::theme('Día del Trabajo', '¡Feliz Día del Trabajo!',
                'Gracias a quienes hacen posible cada entrega.', '#794023', '#994024', '#ffdb87'),
            'dia-de-la-madre' => self::theme('Día de la Madre', '¡Feliz día, mamá!',
                '27 de mayo · Un abrazo para todas las madres de Bolivia.', '#8d305a', '#763362', '#ffcfce'),
            'gran-poder' => self::theme('Fiesta del Gran Poder', '¡Viva el Gran Poder!',
                'La Paz se viste de gala al son de sus bandas y fraternidades.', '#562789', '#9f275c', '#ffdc80'),
            'willka-kuti' => self::theme('Año Nuevo Andino Amazónico Chaqueño', '¡Feliz Año Nuevo Andino Amazónico Chaqueño!',
                'Recibimos los primeros rayos del sol de un nuevo ciclo.', '#81431d', '#a32e26', '#ffe181'),
            'aniversario-de-la-paz' => self::theme('Aniversario de La Paz', '¡Oh linda La Paz!',
                '16 de julio · Bajo la mirada del Illimani.', '#23583e', '#9f2036', '#ffe1a0'),
            'aniversario-de-bolivia' => self::theme('Aniversario de Bolivia', '¡Viva Bolivia!',
                '6 de agosto · La tricolor nos une de frontera a frontera.', '#942232', '#14633f', '#ffdc63'),
            'virgen-de-urcupina' => self::theme('Virgen de Urkupiña', 'Virgen de Urkupiña',
                'Fe y tradición en el corazón de Quillacollo.', '#20538c', '#624388', '#ffe09a'),
            'chutillos' => self::theme('Chutillos', '¡Viva Chutillos!',
                'Potosí celebra a San Bartolomé con música y danza.', '#8d3f29', '#80304c', '#ffcb79'),
            'aniversario-de-cochabamba' => self::theme('Aniversario de Cochabamba', '¡Viva Cochabamba!',
                '14 de septiembre · Un saludo a la ciudad de la eterna primavera.', '#16605e', '#245da2', '#a7e7ff'),
            'primavera-y-estudiante' => self::theme('Primavera y Día del Estudiante', '¡Bienvenida, primavera!',
                '21 de septiembre · Celebramos la amistad y el Día del Estudiante.', '#346632', '#a32963', '#ffda89'),
            'aniversario-de-santa-cruz' => self::theme('Aniversario de Santa Cruz', '¡Viva Santa Cruz!',
                '24 de septiembre · Desde la llanura, con orgullo cruceño.', '#116445', '#225843', '#dcf6bc'),
            'todos-santos' => self::theme('Todos Santos', 'Todos Santos',
                'Entre flores, velas y panes, recordamos a quienes nos acompañaron.', '#603565', '#914329', '#ffd493'),
            'virgen-de-cotoca' => self::theme('Virgen de Cotoca', 'Virgen de Cotoca',
                'La devoción del oriente boliviano se encuentra en Cotoca.', '#1c546b', '#2c6355', '#ffe49e'),
        ];
    }

    private static function theme(string $name, string $greeting, string $message, string $primary, string $accent, string $light): array
    {
        return compact('name', 'greeting', 'message', 'primary', 'accent', 'light');
    }

    public static function activeTheme(): string
    {
        try {
            $theme = AppSetting::getValue(self::SETTING_KEY, 'off');
        } catch (QueryException $exception) {
            // A missing setting table must not prevent public pages from rendering.
            report($exception);

            return 'off';
        }

        return $theme !== 'off' && isset(self::themes()[$theme]) ? $theme : 'off';
    }

    public static function details(string $theme): ?array
    {
        return self::themes()[$theme] ?? null;
    }

    public static function activate(string $theme): void
    {
        AppSetting::setValue(self::SETTING_KEY, $theme);
    }
}
