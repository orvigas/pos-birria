<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Configuracion\Enums\TipoParametro;
use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Configuracion\Models\ConfiguracionSeccion;
use Illuminate\Database\Seeder;

class ConfiguracionBaseSeeder extends Seeder
{
    public function run(): void
    {
        ConfiguracionSeccion::withoutAuditing(static function (): void {
            ConfiguracionParametro::withoutAuditing(static function (): void {
                $seccionesDef = [
                    [
                        'codigo' => 'negocio',
                        'nombre' => 'Datos del Negocio',
                        'descripcion' => 'Información pública usada en Landing, tickets 58mm/80mm, POS y mensajes del bot.',
                        'orden_display' => 1,
                    ],
                    [
                        'codigo' => 'bot_whatsapp',
                        'nombre' => 'Bot de WhatsApp',
                        'descripcion' => 'Interruptores operativos y mensajes del bot automatizado.',
                        'orden_display' => 2,
                    ],
                    [
                        'codigo' => 'envios',
                        'nombre' => 'Envíos y Tarifas por Distancia',
                        'descripcion' => 'Radio máximo de cobertura y tarifas escalonadas cada 2 km.',
                        'orden_display' => 3,
                    ],
                    [
                        'codigo' => 'pagos_bancarios',
                        'nombre' => 'Cuenta para Depósito / Transferencia',
                        'descripcion' => 'Datos bancarios que el bot envía al cliente para validar pago anticipado.',
                        'orden_display' => 4,
                    ],
                    [
                        'codigo' => 'preparacion',
                        'nombre' => 'Tiempos de Preparación y Entrega',
                        'descripcion' => 'Parámetros para calcular dinámicamente el tiempo de espera aproximado.',
                        'orden_display' => 5,
                    ],
                    [
                        'codigo' => 'notificaciones',
                        'nombre' => 'Notificaciones y Alertas',
                        'descripcion' => 'Alertas automáticas por correo a administradores ante fallos críticos del sistema.',
                        'orden_display' => 6,
                    ],
                ];

                /** @var array<string, ConfiguracionSeccion> $secciones */
                $secciones = [];
                foreach ($seccionesDef as $s) {
                    $seccion = ConfiguracionSeccion::withTrashed()->firstOrCreate(
                        ['codigo' => $s['codigo']],
                        [
                            'nombre' => $s['nombre'],
                            'descripcion' => $s['descripcion'],
                            'orden_display' => $s['orden_display'],
                            'activo' => true,
                        ],
                    );
                    if ($seccion->trashed()) {
                        $seccion->restore();
                    }
                    $secciones[$s['codigo']] = $seccion;
                }

                $parametrosDef = [
                    // Negocio
                    ['seccion' => 'negocio', 'llave' => 'negocio.nombre', 'etiqueta' => 'Nombre comercial', 'tipo' => TipoParametro::String, 'default' => 'Birriería El Muñeco', 'publico' => true, 'requerido' => true, 'orden' => 1],
                    ['seccion' => 'negocio', 'llave' => 'negocio.telefono_bot', 'etiqueta' => 'Teléfono del bot de órdenes (solo dígitos con lada)', 'tipo' => TipoParametro::Phone, 'default' => '527352782306', 'publico' => true, 'requerido' => true, 'orden' => 2],
                    ['seccion' => 'negocio', 'llave' => 'negocio.telefono_whatsapp', 'etiqueta' => 'Teléfono WhatsApp del negocio (solo dígitos con lada)', 'tipo' => TipoParametro::Phone, 'default' => '527351599988', 'publico' => true, 'requerido' => true, 'orden' => 2],
                    ['seccion' => 'negocio', 'llave' => 'negocio.telefono_display', 'etiqueta' => 'Teléfono visible en landing y tickets', 'tipo' => TipoParametro::Phone, 'default' => '+52 735 159 9988', 'publico' => true, 'requerido' => false, 'orden' => 3],
                    ['seccion' => 'negocio', 'llave' => 'negocio.correo', 'etiqueta' => 'Correo de contacto', 'tipo' => TipoParametro::Email, 'default' => 'ordenes@birriaelmuneco.com', 'publico' => true, 'requerido' => false, 'orden' => 4],
                    ['seccion' => 'negocio', 'llave' => 'negocio.direccion', 'etiqueta' => 'Dirección del negocio', 'tipo' => TipoParametro::Text, 'default' => 'Birriería El Muñeco, Cuautla, Morelos', 'publico' => true, 'requerido' => true, 'orden' => 5],
                    ['seccion' => 'negocio', 'llave' => 'negocio.ciudad_geocoding', 'etiqueta' => 'Ciudad/Estado para geocodificación', 'tipo' => TipoParametro::String, 'default' => 'Cuautla, Morelos, Mexico', 'publico' => false, 'requerido' => true, 'orden' => 6],
                    ['seccion' => 'negocio', 'llave' => 'negocio.latitud', 'etiqueta' => 'Latitud del negocio (GPS)', 'tipo' => TipoParametro::Decimal, 'default' => '18.81823603166285', 'publico' => true, 'requerido' => true, 'orden' => 7],
                    ['seccion' => 'negocio', 'llave' => 'negocio.longitud', 'etiqueta' => 'Longitud del negocio (GPS)', 'tipo' => TipoParametro::Decimal, 'default' => '-98.96914471124853', 'publico' => true, 'requerido' => true, 'orden' => 8],

                    // Bot WhatsApp
                    ['seccion' => 'bot_whatsapp', 'llave' => 'bot.envios_activos', 'etiqueta' => 'Ofrecer envíos a domicilio en el bot', 'descripcion' => 'Apágalo cuando no tengas repartidores disponibles.', 'tipo' => TipoParametro::Boolean, 'default' => 'true', 'publico' => true, 'requerido' => true, 'orden' => 1],
                    ['seccion' => 'bot_whatsapp', 'llave' => 'bot.mensaje_envios_desactivados', 'etiqueta' => 'Mensaje cuando los envíos están apagados', 'tipo' => TipoParametro::Text, 'default' => 'Por el momento no contamos con repartidores disponibles; solo podemos recibir pedidos para recoger en sucursal.', 'publico' => false, 'requerido' => false, 'orden' => 2],
                    ['seccion' => 'bot_whatsapp', 'llave' => 'bot.minutos_corte_antes_cierre', 'etiqueta' => 'Minutos de corte antes del cierre', 'descripcion' => 'Deja de aceptar pedidos nuevos por WhatsApp estos minutos antes de la hora de cierre del turno.', 'tipo' => TipoParametro::Integer, 'default' => '20', 'publico' => false, 'requerido' => true, 'orden' => 3],
                    ['seccion' => 'bot_whatsapp', 'llave' => 'bot.debounce_segundos', 'etiqueta' => 'Segundos de espera para agrupar mensajes (debounce)', 'descripcion' => 'Agrupa ráfagas de mensajes de texto consecutivos del mismo cliente en una sola respuesta (0 para desactivar).', 'tipo' => TipoParametro::Integer, 'default' => '3', 'publico' => false, 'requerido' => true, 'orden' => 4],
                    ['seccion' => 'bot_whatsapp', 'llave' => 'bot.handoff_timeout_min', 'etiqueta' => 'Minutos de inactividad para cerrar atención humana', 'descripcion' => 'Tiempo máximo sin actividad antes de devolver automáticamente la conversación al bot.', 'tipo' => TipoParametro::Integer, 'default' => '30', 'publico' => false, 'requerido' => true, 'orden' => 5],
                    ['seccion' => 'bot_whatsapp', 'llave' => 'bot.handoff_mostrar_enlace_directo', 'etiqueta' => 'Mostrar enlace directo wa.me al derivar a humano', 'descripcion' => 'Incluye un enlace opcional al WhatsApp del negocio cuando se transfiere al equipo.', 'tipo' => TipoParametro::Boolean, 'default' => 'true', 'publico' => false, 'requerido' => true, 'orden' => 6],
                    ['seccion' => 'bot_whatsapp', 'llave' => 'bot.upsell_activo', 'etiqueta' => 'Sugerir un complemento al finalizar el pedido', 'descripcion' => 'El bot ofrece como máximo un producto adicional por pedido.', 'tipo' => TipoParametro::Boolean, 'default' => 'true', 'publico' => false, 'requerido' => true, 'orden' => 7],
                    ['seccion' => 'bot_whatsapp', 'llave' => 'bot.nlu_ia_activo', 'etiqueta' => 'Usar IA para mensajes que el bot no entienda', 'descripcion' => 'Requiere NLU_API_KEY en el servidor.', 'tipo' => TipoParametro::Boolean, 'default' => 'false', 'publico' => false, 'requerido' => true, 'orden' => 8],
                    ['seccion' => 'bot_whatsapp', 'llave' => 'bot.nlu_ia_modelo', 'etiqueta' => 'Modelo de IA', 'descripcion' => 'ID del modelo, preset (@preset/…) o alias. Pruébalo antes de guardar.', 'tipo' => TipoParametro::String, 'default' => 'google/gemini-3.5-flash-lite', 'publico' => false, 'requerido' => true, 'orden' => 9],
                    ['seccion' => 'bot_whatsapp', 'llave' => 'bot.nlu_ia_modelo_respaldo', 'etiqueta' => 'Modelo de IA de respaldo (opcional)', 'descripcion' => 'Se usa si el principal falla (solo OpenRouter).', 'tipo' => TipoParametro::String, 'default' => '', 'publico' => false, 'requerido' => false, 'orden' => 10],

                    // Envíos
                    ['seccion' => 'envios', 'llave' => 'envios.max_km', 'etiqueta' => 'Distancia máxima de envío (km)', 'tipo' => TipoParametro::Decimal, 'default' => '8', 'publico' => false, 'requerido' => true, 'orden' => 1],
                    ['seccion' => 'envios', 'llave' => 'envios.haversine_factor', 'etiqueta' => 'Factor de corrección vial (fallback Haversine)', 'tipo' => TipoParametro::Decimal, 'default' => '1.30', 'publico' => false, 'requerido' => true, 'orden' => 2],
                    ['seccion' => 'envios', 'llave' => 'envios.tarifa_2km', 'etiqueta' => 'Tarifa envío 0 a 2 km (MXN)', 'tipo' => TipoParametro::Decimal, 'default' => '20.00', 'publico' => false, 'requerido' => true, 'orden' => 3],
                    ['seccion' => 'envios', 'llave' => 'envios.tarifa_4km', 'etiqueta' => 'Tarifa envío 2 a 4 km (MXN)', 'tipo' => TipoParametro::Decimal, 'default' => '35.00', 'publico' => false, 'requerido' => true, 'orden' => 4],
                    ['seccion' => 'envios', 'llave' => 'envios.tarifa_6km', 'etiqueta' => 'Tarifa envío 4 a 6 km (MXN)', 'tipo' => TipoParametro::Decimal, 'default' => '50.00', 'publico' => false, 'requerido' => true, 'orden' => 5],
                    ['seccion' => 'envios', 'llave' => 'envios.tarifa_8km', 'etiqueta' => 'Tarifa envío 6 a 8 km (MXN)', 'tipo' => TipoParametro::Decimal, 'default' => '70.00', 'publico' => false, 'requerido' => true, 'orden' => 6],

                    // Pagos Bancarios
                    ['seccion' => 'pagos_bancarios', 'llave' => 'pagos.banco', 'etiqueta' => 'Banco', 'tipo' => TipoParametro::String, 'default' => '', 'publico' => false, 'requerido' => false, 'orden' => 1],
                    ['seccion' => 'pagos_bancarios', 'llave' => 'pagos.titular', 'etiqueta' => 'Nombre del titular de la cuenta', 'tipo' => TipoParametro::String, 'default' => '', 'publico' => false, 'requerido' => false, 'orden' => 2],
                    ['seccion' => 'pagos_bancarios', 'llave' => 'pagos.clabe', 'etiqueta' => 'CLABE interbancaria (18 dígitos)', 'tipo' => TipoParametro::String, 'default' => '', 'publico' => false, 'requerido' => false, 'orden' => 3],
                    ['seccion' => 'pagos_bancarios', 'llave' => 'pagos.numero_cuenta', 'etiqueta' => 'Número de cuenta', 'tipo' => TipoParametro::String, 'default' => '', 'publico' => false, 'requerido' => false, 'orden' => 4],
                    ['seccion' => 'pagos_bancarios', 'llave' => 'pagos.numero_tarjeta', 'etiqueta' => 'Número de tarjeta (para depósito en OXXO/practicaja)', 'tipo' => TipoParametro::String, 'default' => '', 'publico' => false, 'requerido' => false, 'orden' => 5],
                    ['seccion' => 'pagos_bancarios', 'llave' => 'pagos.instrucciones', 'etiqueta' => 'Instrucciones de pago enviadas por el bot', 'tipo' => TipoParametro::Text, 'default' => 'Realiza tu transferencia o depósito con el monto exacto y envíanos aquí mismo la foto o PDF de tu comprobante para validar y comenzar a preparar tu pedido.', 'publico' => false, 'requerido' => false, 'orden' => 6],
                    ['seccion' => 'pagos_bancarios', 'llave' => 'pagos.retencion_comprobantes_dias', 'etiqueta' => 'Rotación de comprobantes (días de retención)', 'descripcion' => 'Días antes de purgar archivos físicos de comprobantes ya resueltos (30 = mensual, 60 = bimestral, 90 = trimestral).', 'tipo' => TipoParametro::Integer, 'default' => '60', 'publico' => false, 'requerido' => true, 'orden' => 7],
                    ['seccion' => 'pagos_bancarios', 'llave' => 'bot.ttl_pendiente_pago_min', 'etiqueta' => 'Vigencia de orden pendiente de pago WhatsApp (minutos)', 'descripcion' => 'Minutos máximos de espera antes de cancelar automáticamente una orden de WhatsApp sin comprobante de pago.', 'tipo' => TipoParametro::Integer, 'default' => '30', 'publico' => false, 'requerido' => true, 'orden' => 8],

                    // Preparación
                    ['seccion' => 'preparacion', 'llave' => 'preparacion.tiempo_base_min', 'etiqueta' => 'Tiempo base de preparación (minutos)', 'tipo' => TipoParametro::Integer, 'default' => '15', 'publico' => false, 'requerido' => true, 'orden' => 1],
                    ['seccion' => 'preparacion', 'llave' => 'preparacion.umbral_items_base', 'etiqueta' => 'Cantidad de piezas cubiertas por tiempo base', 'tipo' => TipoParametro::Integer, 'default' => '4', 'publico' => false, 'requerido' => true, 'orden' => 2],
                    ['seccion' => 'preparacion', 'llave' => 'preparacion.minutos_por_item_extra', 'etiqueta' => 'Minutos extra por cada pieza adicional', 'tipo' => TipoParametro::Integer, 'default' => '2', 'publico' => false, 'requerido' => true, 'orden' => 3],
                    ['seccion' => 'preparacion', 'llave' => 'preparacion.rango_holgura_min', 'etiqueta' => 'Holgura de rango mostrado (ej. +5 -> 15 a 20 min)', 'tipo' => TipoParametro::Integer, 'default' => '5', 'publico' => false, 'requerido' => true, 'orden' => 4],
                    ['seccion' => 'preparacion', 'llave' => 'preparacion.tiempo_max_min', 'etiqueta' => 'Tope máximo de espera sugerido (minutos)', 'tipo' => TipoParametro::Integer, 'default' => '45', 'publico' => false, 'requerido' => true, 'orden' => 5],
                    ['seccion' => 'preparacion', 'llave' => 'preparacion.minutos_extra_envio', 'etiqueta' => 'Minutos adicionales cuando es envío a domicilio', 'tipo' => TipoParametro::Integer, 'default' => '10', 'publico' => false, 'requerido' => true, 'orden' => 6],

                    // Notificaciones y Alertas
                    ['seccion' => 'notificaciones', 'llave' => 'notificaciones.alertas_criticas_activas', 'etiqueta' => 'Enviar alertas por correo ante fallos críticos', 'descripcion' => 'Notifica automáticamente a los administradores activos ante errores 500+, fallos de BD/Redis, jobs o errores fatales del POS.', 'tipo' => TipoParametro::Boolean, 'default' => 'true', 'publico' => false, 'requerido' => true, 'orden' => 1],
                    ['seccion' => 'notificaciones', 'llave' => 'notificaciones.alertas_cooldown_min', 'etiqueta' => 'Cooldown entre alertas repetidas (minutos)', 'descripcion' => 'Evita correos duplicados para el mismo error durante este periodo (mínimo 1 minuto).', 'tipo' => TipoParametro::Integer, 'default' => '15', 'publico' => false, 'requerido' => true, 'orden' => 2],
                    ['seccion' => 'notificaciones', 'llave' => 'notificaciones.alertas_correos_extra', 'etiqueta' => 'Correos adicionales para alertas críticas', 'descripcion' => 'Lista opcional separada por comas (ej. soporte@dominio.com, admin@gmail.com) además de los administradores activos.', 'tipo' => TipoParametro::String, 'default' => '', 'publico' => false, 'requerido' => false, 'orden' => 3],
                ];

                foreach ($parametrosDef as $p) {
                    // IMPORTANTE: firstOrCreate por llave para NUNCA sobrescribir valores editados en producción
                    $param = ConfiguracionParametro::withTrashed()->firstOrCreate(
                        ['llave' => $p['llave']],
                        [
                            'seccion_id' => $secciones[$p['seccion']]->id,
                            'etiqueta' => $p['etiqueta'],
                            'descripcion' => $p['descripcion'] ?? null,
                            'tipo' => $p['tipo'],
                            'valor' => $p['default'],
                            'valor_default' => $p['default'],
                            'es_publico' => $p['publico'],
                            'requerido' => $p['requerido'],
                            'orden_display' => $p['orden'],
                            'activo' => true,
                        ],
                    );
                    if ($param->trashed()) {
                        $param->restore();
                    }
                }
            });
        });
    }
}
