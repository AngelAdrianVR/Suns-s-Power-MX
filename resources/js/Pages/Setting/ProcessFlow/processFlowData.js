/**
 * Proceso operativo completo de Sun's Power MX:
 * captación → visita técnica → orden de servicio → ejecución → cobranza → postventa.
 *
 * Este archivo es la fuente única de datos para las dos vistas del diagrama:
 *  - processPhases: vista narrativa paso a paso.
 *  - flowStages:    vista de diagrama de flujo (nodos anidados con ramificaciones).
 */

export const ROLE_META = {
    cliente: { label: 'Cliente', badge: 'bg-slate-100 text-slate-700 ring-slate-200', bar: 'bg-slate-400' },
    direccion: { label: 'Dirección (Admin)', badge: 'bg-purple-50 text-purple-700 ring-purple-200', bar: 'bg-purple-400' },
    ventas: { label: 'Ventas', badge: 'bg-blue-50 text-blue-700 ring-blue-200', bar: 'bg-blue-400' },
    tecnico: { label: 'Técnico', badge: 'bg-emerald-50 text-emerald-700 ring-emerald-200', bar: 'bg-emerald-400' },
    admin: { label: 'Administración', badge: 'bg-amber-50 text-amber-700 ring-amber-200', bar: 'bg-amber-400' },
    almacen: { label: 'Almacén', badge: 'bg-cyan-50 text-cyan-700 ring-cyan-200', bar: 'bg-cyan-400' },
    cobranza: { label: 'Cobranza', badge: 'bg-pink-50 text-pink-700 ring-pink-200', bar: 'bg-pink-400' },
    postventa: { label: 'Postventa', badge: 'bg-indigo-50 text-indigo-700 ring-indigo-200', bar: 'bg-indigo-400' },
    sistema: { label: 'Sistema', badge: 'bg-gray-100 text-gray-600 ring-gray-200', bar: 'bg-gray-400' },
};

export const SYMBOLS = [
    { type: 'start', label: 'Inicio / Fin', meaning: 'Abre o cierra el proceso (óvalo).' },
    { type: 'process', label: 'Actividad', meaning: 'Tarea o paso que ejecuta un rol (rectángulo).' },
    { type: 'decision', label: 'Decisión', meaning: 'Punto de ramificación Sí / No (rombo).' },
    { type: 'document', label: 'Documento', meaning: 'Se genera o valida un documento (rectángulo con esquina doblada).' },
    { type: 'connector', label: 'Conector', meaning: 'Continúa en otra fase o regresa a un paso anterior (círculo).' },
    { type: 'note', label: 'Nota / Sistema', meaning: 'Registro automático del sistema o aclaración (rectángulo punteado).' },
    { type: 'arrow', label: 'Flujo', meaning: 'Dirección del proceso (flecha).' },
];

/* ------------------------------------------------------------------ */
/* VISTA 1: PASO A PASO                                                */
/* ------------------------------------------------------------------ */

export const processPhases = [
    {
        id: 'captacion',
        number: 1,
        title: 'Captación y agenda',
        goal: 'Convertir un prospecto en una visita técnica calendarizada.',
        roles: ['ventas', 'cliente'],
        steps: [
            {
                title: 'Registro del prospecto',
                role: 'ventas',
                desc: 'Alta en el módulo de Clientes con tipo “Prospecto”, contactos, dirección completa y coordenadas. Puede registrarse también como “Cliente” si ya compró antes.',
                system: 'Clientes',
            },
            {
                title: 'Agenda de la visita técnica',
                role: 'ventas',
                desc: 'Se captura fecha y hora, vendedor responsable, técnico asignado, sistema de interés, cantidad y capacidad de módulos, y si se requiere escalera larga.',
                system: 'Visitas técnicas · estatus Pendiente',
            },
            {
                title: 'Confirmación con el cliente',
                role: 'ventas',
                desc: 'Se confirma la cita por teléfono o WhatsApp. Si el cliente no puede, se reprograma; si rechaza, se documenta el motivo.',
                system: 'Visitas técnicas',
            },
        ],
        branches: [
            {
                condition: '¿El cliente confirma la cita?',
                yes: 'La visita queda en estatus “Pendiente” y pasa a ejecución en campo.',
                no: 'Se ofrece nueva fecha (estatus “Reprogramada”). Si no se logra, la visita queda “Rechazada” con motivo y el prospecto continúa en seguimiento comercial.',
            },
        ],
    },
    {
        id: 'visita',
        number: 2,
        title: 'Visita técnica en sitio',
        goal: 'Levantar la información técnica y las evidencias necesarias para cotizar.',
        roles: ['tecnico', 'ventas'],
        steps: [
            {
                title: 'Checklist en sitio',
                role: 'tecnico',
                desc: 'Revisión de fachada, medidor, centro de carga y panel secundario. Se registra si requiere preparación del medidor o instalación previa.',
                system: 'Visitas técnicas · evidencias fotográficas',
            },
            {
                title: 'Levantamiento técnico',
                role: 'tecnico',
                desc: 'Consumo, voltaje, número de hilos, cantidad y capacidad de módulos, tipo de sistema (Interconectado, Autónomo, Multimodo, Respaldo, Bombeo u Otro), generación estimada y ahorro mensual proyectado.',
                system: 'Visitas técnicas',
            },
            {
                title: 'Presupuesto preliminar',
                role: 'tecnico',
                desc: 'Se captura el presupuesto estimado con el que Ventas armará la propuesta formal.',
                system: 'Visitas técnicas · presupuesto',
            },
            {
                title: 'Cierre de la visita',
                role: 'ventas',
                desc: 'Ventas valida la información con el cliente y marca la visita como “Terminada”.',
                system: 'Visitas técnicas · estatus Terminada',
            },
        ],
        branches: [
            {
                condition: '¿El proyecto es técnicamente viable?',
                yes: 'La visita se marca “Terminada” y el prospecto pasa a propuesta comercial.',
                no: 'La visita se marca “Rechazada” con el motivo técnico y se notifica al cliente; el expediente se conserva para futuras oportunidades.',
            },
        ],
    },
    {
        id: 'propuesta',
        number: 3,
        title: 'Propuesta comercial, preinstalación y orden de servicio',
        goal: 'Cerrar la venta y formalizar la orden de servicio con su plan de pagos.',
        roles: ['ventas', 'cliente', 'admin'],
        steps: [
            {
                title: 'Propuesta comercial',
                role: 'ventas',
                desc: 'Se prepara la propuesta con partidas (productos y servicios), precio total y condiciones. Se define la forma de pago: Contado, 3, 6, 9 o 12 MSI, o plan Personalizado.',
                system: 'Órdenes de servicio · Cotización',
            },
            {
                title: 'Plan de pagos',
                role: 'ventas',
                desc: 'Se define anticipo, día de pago y mes de la primera mensualidad. El sistema genera las cuotas proyectadas al aceptar la orden.',
                system: 'Órdenes de servicio · cuotas',
            },
            {
                title: 'Verificación de preinstalación',
                role: 'admin',
                desc: 'Si el medidor o el sitio requieren preparación, se marca “Requiere preinstalación”, se detalla el trabajo y se asigna al responsable antes de la instalación.',
                system: 'Órdenes de servicio · preinstalación',
            },
            {
                title: 'Creación de la orden de servicio',
                role: 'ventas',
                desc: 'Al aceptar el cliente se crea la orden desde la visita técnica: conserva dirección, datos eléctricos, tipo de sistema, presupuesto y número de servicio. La orden nace en estatus “Aceptado”.',
                system: 'Órdenes de servicio · Aceptado',
            },
            {
                title: 'Sincronización de tareas y evidencias',
                role: 'sistema',
                desc: 'El sistema copia las plantillas de tareas, evidencias y productos del tipo de sistema a la nueva orden.',
                system: 'Plantillas de tareas · automático',
            },
        ],
        branches: [
            {
                condition: '¿El cliente acepta la propuesta?',
                yes: 'Se crea la orden de servicio (estatus “Aceptado”) y arranca el proceso operativo.',
                no: 'Si hay margen se ajusta precio o plan y se reenvía. Si definitivamente no acepta, la oportunidad se cierra como “Cotización no aceptada” y queda en seguimiento comercial.',
            },
        ],
    },
    {
        id: 'formalizacion',
        number: 4,
        title: 'Formalización administrativa',
        goal: 'Dejar la orden y el expediente listos para ejecutarse.',
        roles: ['admin', 'ventas', 'cliente'],
        steps: [
            {
                title: 'Datos completos de la orden',
                role: 'ventas',
                desc: 'Se confirman dirección de instalación, capacidad instalada, voltaje, número de unidades, series de paneles y microinversores.',
                system: 'Órdenes de servicio',
            },
            {
                title: 'Documentación legal',
                role: 'admin',
                desc: 'Contrato, carta poder, cambio de nombre ante CFE y demás formatos del expediente. Se generan desde el sistema y se firman con el cliente.',
                system: 'Documentación de servicio',
            },
            {
                title: 'Trámite de interconexión CFE',
                role: 'admin',
                desc: 'Para sistemas interconectados se integra solicitud ARCO CFE, anexo 2 y diagrama unifilar; se da seguimiento hasta la aprobación.',
                system: 'Solicitud ARCO · Anexo 2 · Diagrama unifilar',
            },
            {
                title: 'Registro de documentos del cliente',
                role: 'admin',
                desc: 'El expediente se adjunta al cliente y a la orden, con control de versiones de cada documento regenerado.',
                system: 'Clientes · Documentos',
            },
        ],
        branches: [
            {
                condition: '¿El sistema requiere interconexión con CFE?',
                yes: 'Se ejecuta el trámite ante CFE en paralelo a la instalación (solicitud ARCO, anexo 2 y diagrama unifilar).',
                no: 'Sistema autónomo o aislado: no se genera trámite de interconexión, solo la documentación interna.',
            },
        ],
    },
    {
        id: 'planeacion',
        number: 5,
        title: 'Planeación y logística',
        goal: 'Asegurar tareas asignadas, personal y material antes de instalar.',
        roles: ['admin', 'almacen', 'tecnico'],
        steps: [
            {
                title: 'Asignación de técnicos',
                role: 'admin',
                desc: 'Se define técnico responsable y fechas de inicio. Las tareas se asignan desde el tablero de tareas.',
                system: 'Tareas (PMS)',
            },
            {
                title: 'Verificación de inventario',
                role: 'almacen',
                desc: 'Se revisan los productos de la orden contra el stock disponible en la sucursal.',
                system: 'Productos · Almacén',
            },
            {
                title: 'Compras de material faltante',
                role: 'almacen',
                desc: 'Si falta material se genera orden de compra al proveedor y se recibe en almacén antes de la instalación.',
                system: 'Órdenes de compra',
            },
            {
                title: 'Surtido y resguardo de material',
                role: 'almacen',
                desc: 'El material se reserva y se entrega al técnico con vale de salida.',
                system: 'Movimientos de stock',
            },
        ],
        branches: [
            {
                condition: '¿Hay inventario suficiente?',
                yes: 'El material se surte directo de almacén y la instalación se mantiene en fecha.',
                no: 'Se genera orden de compra, se recibe material y hasta entonces se confirma la fecha de instalación.',
            },
        ],
    },
    {
        id: 'ejecucion',
        number: 6,
        title: 'Ejecución en campo',
        goal: 'Instalar el sistema, cerrar tareas con evidencia y conciliar el material.',
        roles: ['tecnico', 'almacen', 'admin'],
        steps: [
            {
                title: 'Inicio de la instalación',
                role: 'admin',
                desc: 'La orden pasa de “Aceptado” a “En Proceso” y se registra la fecha de arranque.',
                system: 'Órdenes de servicio · En Proceso',
            },
            {
                title: 'Ejecución de tareas',
                role: 'tecnico',
                desc: 'El técnico ejecuta cada tarea del tablero (Pendiente → En proceso → Completado) y sube las evidencias fotográficas obligatorias.',
                system: 'Tareas (PMS) · evidencias',
            },
            {
                title: 'Reporte de instalación',
                role: 'tecnico',
                desc: 'Se capturan series de paneles y microinversores, se actualiza el diagrama unifilar y se describen los trabajos realizados.',
                system: 'Órdenes de servicio · reporte',
            },
            {
                title: 'Conciliación de material',
                role: 'almacen',
                desc: 'Se registra la cantidad realmente usada de cada producto y se ajusta el inventario.',
                system: 'Almacén · conciliación',
            },
            {
                title: 'Cierre de la orden',
                role: 'admin',
                desc: 'Solo se permite completar la orden cuando todas las tareas están cerradas y todo el material está conciliado. Se guarda la fecha de finalización.',
                system: 'Órdenes de servicio · Completado',
            },
        ],
        branches: [
            {
                condition: '¿Tareas y material completos?',
                yes: 'La orden pasa a “Completado” y sigue a cierre administrativo y facturación.',
                no: 'Se bloquea el cierre: el técnico reporta pendientes, se reasigna material o personal y la orden permanece “En Proceso”.',
            },
        ],
    },
    {
        id: 'facturacion',
        number: 7,
        title: 'Cierre administrativo y facturación',
        goal: 'Validar el expediente y emitir la factura.',
        roles: ['admin', 'cobranza'],
        steps: [
            {
                title: 'Revisión del expediente',
                role: 'admin',
                desc: 'Se verifica que contrato, documentación CFE y evidencias estén completos y firmados.',
                system: 'Documentación de servicio',
            },
            {
                title: 'Validación de pagos aplicados',
                role: 'cobranza',
                desc: 'Se confirma que el anticipo y los abonos estén registrados y ligados a la orden.',
                system: 'Pagos · cuotas',
            },
            {
                title: 'Facturación',
                role: 'admin',
                desc: 'Se emite la factura y la orden pasa a estatus “Facturado”.',
                system: 'Órdenes de servicio · Facturado',
            },
        ],
    },
    {
        id: 'cobranza',
        number: 8,
        title: 'Cobranza y pagos',
        goal: 'Cobrar el saldo en tiempo y con trazabilidad de cada abono.',
        roles: ['cobranza', 'cliente', 'admin'],
        steps: [
            {
                title: 'Registro del anticipo',
                role: 'cobranza',
                desc: 'Se registra el anticipo con método de pago, referencia y comprobante. Reduce las cuotas proyectadas.',
                system: 'Pagos · anticipo',
            },
            {
                title: 'Cobranza mensual',
                role: 'cobranza',
                desc: 'Se registran los abonos de cada cuota; el sistema marca la cuota como pagada y actualiza el saldo de la orden y del cliente.',
                system: 'Pagos · cuotas',
            },
            {
                title: 'Pagos desde el portal',
                role: 'cliente',
                desc: 'El cliente puede subir su comprobante desde el portal. Administración valida o rechaza el abono antes de aplicarlo.',
                system: 'Portal de clientes · validación de abonos',
            },
            {
                title: 'Recordatorios y estado de cuenta',
                role: 'cobranza',
                desc: 'Se envían recordatorios de pago y se comparte el estado de cuenta del cliente (vista o PDF).',
                system: 'Recordatorios · Estado de cuenta',
            },
            {
                title: 'Interés moratorio',
                role: 'sistema',
                desc: 'Después de 5 días de gracia se calcula interés del 10% mensual compuesto por día sobre la cuota vencida.',
                system: 'Cuotas · interés automático',
            },
        ],
        branches: [
            {
                condition: '¿La cuota se pagó en fecha?',
                yes: 'La cuota queda “A tiempo” o “Pagado” y no genera interés.',
                no: 'Entre 6 y 10 días de atraso la cuota es “Extemporánea” (con recordatorio). Con 11 días o más es “Incumplida” y se aplica interés moratorio.',
            },
            {
                condition: '¿El saldo quedó liquidado?',
                yes: 'La orden se marca como liquidada y el cliente queda al corriente; continúa la postventa.',
                no: 'Se mantiene la cobranza mensual y el seguimiento del saldo pendiente.',
            },
        ],
    },
    {
        id: 'postventa',
        number: 9,
        title: 'Postventa y garantía',
        goal: 'Atender fallas, dar mantenimiento y conservar la relación con el cliente.',
        roles: ['postventa', 'tecnico', 'cliente'],
        steps: [
            {
                title: 'Reporte del cliente',
                role: 'cliente',
                desc: 'El cliente reporta una falla o duda; se abre un ticket con prioridad y descripción.',
                system: 'Tickets · Abierto',
            },
            {
                title: 'Diagnóstico',
                role: 'postventa',
                desc: 'Se analiza el caso con el historial de la orden y se determina si requiere visita o se resuelve a distancia.',
                system: 'Tickets · En Proceso',
            },
            {
                title: 'Atención en sitio',
                role: 'tecnico',
                desc: 'Si requiere trabajo físico se agenda visita técnica o se genera una nueva orden de servicio ligada al ticket.',
                system: 'Visitas técnicas · Órdenes de servicio',
            },
            {
                title: 'Resolución y cierre',
                role: 'postventa',
                desc: 'Se documenta la solución, se cierra el ticket como “Resuelto” y posteriormente “Cerrado”.',
                system: 'Tickets · Resuelto / Cerrado',
            },
            {
                title: 'Mantenimiento preventivo',
                role: 'postventa',
                desc: 'Se programan mantenimientos periódicos al sistema instalado y se da seguimiento hasta realizarlos.',
                system: 'Mantenimientos · Programado / Realizado',
            },
        ],
        branches: [
            {
                condition: '¿La falla requiere visita técnica?',
                yes: 'Se agenda una nueva visita y, de ser necesario, una orden de servicio de garantía.',
                no: 'Se resuelve de forma remota, se documenta y se cierra el ticket.',
            },
        ],
    },
];

/* ------------------------------------------------------------------ */
/* VISTA 2: DIAGRAMA DE FLUJO                                          */
/* ------------------------------------------------------------------ */

export const flowStages = [
    {
        id: 'captacion',
        title: 'Captación y agenda',
        subtitle: 'Fase 1 · Prospecto → visita programada',
        roles: ['ventas', 'cliente'],
        root: {
            type: 'start',
            title: 'Prospecto interesado en el sistema solar',
            role: 'cliente',
            next: {
                type: 'process',
                title: 'Registrar prospecto en Clientes',
                role: 'ventas',
                desc: 'Contactos, dirección completa y coordenadas.',
                next: {
                    type: 'process',
                    title: 'Agendar visita técnica',
                    role: 'ventas',
                    desc: 'Fecha, vendedor, técnico asignado y datos del sistema.',
                    next: {
                        type: 'decision',
                        title: '¿El cliente confirma la cita?',
                        role: 'cliente',
                        branches: [
                            {
                                label: 'Sí',
                                tone: 'yes',
                                node: {
                                    type: 'note',
                                    title: 'Visita en estatus “Pendiente”',
                                    role: 'sistema',
                                    desc: 'Queda lista para ejecutarse en campo.',
                                },
                            },
                            {
                                label: 'No',
                                tone: 'no',
                                node: {
                                    type: 'decision',
                                    title: '¿Se puede reprogramar?',
                                    role: 'ventas',
                                    branches: [
                                        {
                                            label: 'Sí',
                                            tone: 'yes',
                                            node: {
                                                type: 'process',
                                                title: 'Reagendar la visita',
                                                role: 'ventas',
                                                desc: 'Estatus “Reprogramada” con nuevo motivo/fecha.',
                                            },
                                        },
                                        {
                                            label: 'No',
                                            tone: 'no',
                                            node: {
                                                type: 'end',
                                                title: 'Visita “Rechazada”',
                                                role: 'ventas',
                                                desc: 'Se registra el motivo. El prospecto queda en seguimiento comercial.',
                                            },
                                        },
                                    ],
                                },
                            },
                        ],
                        next: {
                            type: 'connector',
                            title: 'Continúa en la fase 2 · Visita técnica',
                            role: 'sistema',
                        },
                    },
                },
            },
        },
    },
    {
        id: 'visita',
        title: 'Visita técnica en sitio',
        subtitle: 'Fase 2 · Levantamiento y evidencias',
        roles: ['tecnico', 'ventas'],
        root: {
            type: 'connector',
            title: 'Llega de la fase 1',
            role: 'tecnico',
            next: {
                type: 'process',
                title: 'Checklist en sitio',
                role: 'tecnico',
                desc: 'Fachada, medidor, centro de carga y panel secundario.',
                next: {
                    type: 'document',
                    title: 'Capturar evidencias fotográficas',
                    role: 'tecnico',
                    desc: 'Fotos obligatorias de cada punto del checklist.',
                    next: {
                        type: 'process',
                        title: 'Levantamiento técnico y presupuesto',
                        role: 'tecnico',
                        desc: 'Consumo, voltaje, hilos, módulos, capacidad, generación y ahorro.',
                        next: {
                            type: 'decision',
                            title: '¿El proyecto es técnicamente viable?',
                            role: 'tecnico',
                            branches: [
                                {
                                    label: 'Sí',
                                    tone: 'yes',
                                    node: {
                                        type: 'process',
                                        title: 'Visita “Terminada”',
                                        role: 'ventas',
                                        desc: 'Ventas valida datos con el cliente.',
                                    },
                                },
                                {
                                    label: 'No',
                                    tone: 'no',
                                    node: {
                                        type: 'end',
                                        title: 'Visita “Rechazada”',
                                        role: 'ventas',
                                        desc: 'Motivo técnico documentado y notificado al cliente.',
                                    },
                                },
                            ],
                            next: {
                                type: 'connector',
                                title: 'Continúa en la fase 3 · Propuesta',
                                role: 'sistema',
                            },
                        },
                    },
                },
            },
        },
    },
    {
        id: 'propuesta',
        title: 'Propuesta comercial y aceptación',
        subtitle: 'Fase 3 · Cotización → orden de servicio',
        roles: ['ventas', 'cliente', 'admin'],
        root: {
            type: 'connector',
            title: 'Llega de la fase 2',
            role: 'ventas',
            next: {
                type: 'document',
                title: 'Elaborar propuesta comercial',
                role: 'ventas',
                desc: 'Partidas, precio total y condiciones.',
                next: {
                    type: 'process',
                    title: 'Definir plan de pagos',
                    role: 'ventas',
                    desc: 'Contado, 3/6/9/12 MSI o Personalizado. Anticipo, día de pago y primera mensualidad.',
                    next: {
                        type: 'decision',
                        title: '¿El cliente acepta la propuesta?',
                        role: 'cliente',
                        branches: [
                            {
                                label: 'Sí',
                                tone: 'yes',
                                node: {
                                    type: 'process',
                                    title: 'Crear orden de servicio desde la visita',
                                    role: 'ventas',
                                    desc: 'Estatus “Aceptado”. Se copian datos técnicos y dirección.',
                                    next: {
                                        type: 'note',
                                        title: 'El sistema genera tareas, evidencias y cuotas',
                                        role: 'sistema',
                                        desc: 'Según el tipo de sistema contratado.',
                                    },
                                },
                            },
                            {
                                label: 'No',
                                tone: 'no',
                                node: {
                                    type: 'decision',
                                    title: '¿Se puede ajustar la propuesta?',
                                    role: 'ventas',
                                    branches: [
                                        {
                                            label: 'Sí',
                                            tone: 'yes',
                                            node: {
                                                type: 'connector',
                                                title: 'Regresa a propuesta comercial',
                                                role: 'ventas',
                                                desc: 'Se ajusta precio o plan de pagos.',
                                            },
                                        },
                                        {
                                            label: 'No',
                                            tone: 'no',
                                            node: {
                                                type: 'end',
                                                title: 'Cotización no aceptada',
                                                role: 'ventas',
                                                desc: 'Se cierra la oportunidad con seguimiento comercial.',
                                            },
                                        },
                                    ],
                                },
                            },
                        ],
                        next: {
                            type: 'connector',
                            title: 'Continúa en la fase 4 · Formalización',
                            role: 'sistema',
                        },
                    },
                },
            },
        },
    },
    {
        id: 'formalizacion',
        title: 'Formalización administrativa',
        subtitle: 'Fase 4 · Expediente y trámites',
        roles: ['admin', 'ventas', 'cliente'],
        root: {
            type: 'connector',
            title: 'Llega de la fase 3',
            role: 'admin',
            next: {
                type: 'document',
                title: 'Completar datos de la orden',
                role: 'ventas',
                desc: 'Dirección de instalación, capacidad, voltaje, series de equipos.',
                next: {
                    type: 'document',
                    title: 'Elaborar documentación legal',
                    role: 'admin',
                    desc: 'Contrato, carta poder y cambio de nombre.',
                    next: {
                        type: 'decision',
                        title: '¿Requiere interconexión con CFE?',
                        role: 'admin',
                        branches: [
                            {
                                label: 'Sí',
                                tone: 'yes',
                                node: {
                                    type: 'document',
                                    title: 'Integrar expediente CFE',
                                    role: 'admin',
                                    desc: 'Solicitud ARCO, anexo 2 y diagrama unifilar. Seguimiento hasta aprobación.',
                                },
                            },
                            {
                                label: 'No',
                                tone: 'no',
                                node: {
                                    type: 'note',
                                    title: 'Sistema autónomo / aislado',
                                    role: 'sistema',
                                    desc: 'No se genera trámite de interconexión.',
                                },
                            },
                        ],
                        next: {
                            type: 'decision',
                            title: '¿Requiere preinstalación?',
                            role: 'admin',
                            branches: [
                                {
                                    label: 'Sí',
                                    tone: 'yes',
                                    node: {
                                        type: 'process',
                                        title: 'Asignar trabajo de preinstalación',
                                        role: 'admin',
                                        desc: 'Se agenda antes de la instalación definitiva.',
                                    },
                                },
                                {
                                    label: 'No',
                                    tone: 'no',
                                    node: {
                                        type: 'note',
                                        title: 'Sin preinstalación',
                                        role: 'sistema',
                                        desc: 'El sitio está listo para instalar.',
                                    },
                                },
                            ],
                            next: {
                                type: 'connector',
                                title: 'Continúa en la fase 5 · Planeación',
                                role: 'sistema',
                            },
                        },
                    },
                },
            },
        },
    },
    {
        id: 'planeacion',
        title: 'Planeación y logística',
        subtitle: 'Fase 5 · Tareas, personal y material',
        roles: ['admin', 'almacen', 'tecnico'],
        root: {
            type: 'connector',
            title: 'Llega de la fase 4',
            role: 'admin',
            next: {
                type: 'process',
                title: 'Asignar técnicos y programar',
                role: 'admin',
                desc: 'Tareas del tablero asignadas con fecha.',
                next: {
                    type: 'decision',
                    title: '¿Hay inventario suficiente?',
                    role: 'almacen',
                    branches: [
                        {
                            label: 'Sí',
                            tone: 'yes',
                            node: {
                                type: 'process',
                                title: 'Reservar y surtir material',
                                role: 'almacen',
                                desc: 'Salida de almacén con vale al técnico.',
                            },
                        },
                        {
                            label: 'No',
                            tone: 'no',
                            node: {
                                type: 'document',
                                title: 'Generar orden de compra',
                                role: 'almacen',
                                desc: 'Compra al proveedor del material faltante.',
                                next: {
                                    type: 'process',
                                    title: 'Recepción de material',
                                    role: 'almacen',
                                    desc: 'Entrada a inventario y surtido a la orden.',
                                },
                            },
                        },
                    ],
                    next: {
                        type: 'connector',
                        title: 'Continúa en la fase 6 · Ejecución',
                        role: 'sistema',
                    },
                },
            },
        },
    },
    {
        id: 'ejecucion',
        title: 'Ejecución en campo',
        subtitle: 'Fase 6 · Instalación y conciliación',
        roles: ['tecnico', 'almacen', 'admin'],
        root: {
            type: 'connector',
            title: 'Llega de la fase 5',
            role: 'tecnico',
            next: {
                type: 'process',
                title: 'Orden pasa a “En Proceso”',
                role: 'admin',
                desc: 'Se registra la fecha de inicio de instalación.',
                next: {
                    type: 'process',
                    title: 'Ejecutar tareas y subir evidencias',
                    role: 'tecnico',
                    desc: 'Pendiente → En proceso → Completado, con fotos obligatorias.',
                    next: {
                        type: 'decision',
                        title: '¿Hay bloqueo por material o condiciones?',
                        role: 'tecnico',
                        branches: [
                            {
                                label: 'Sí',
                                tone: 'yes',
                                node: {
                                    type: 'connector',
                                    title: 'Regresa a planeación',
                                    role: 'admin',
                                    desc: 'Se consigue material, se reagenda o se refuerza el personal.',
                                },
                            },
                            {
                                label: 'No',
                                tone: 'no',
                                node: {
                                    type: 'note',
                                    title: 'La instalación continúa',
                                    role: 'sistema',
                                },
                            },
                        ],
                        next: {
                            type: 'document',
                            title: 'Reporte de instalación y diagrama unifilar',
                            role: 'tecnico',
                            desc: 'Series de paneles y microinversores, trabajos realizados.',
                            next: {
                                type: 'process',
                                title: 'Conciliar material usado',
                                role: 'almacen',
                                desc: 'Ajuste de inventario con cantidades reales.',
                                next: {
                                    type: 'decision',
                                    title: '¿Tareas y material completos?',
                                    role: 'admin',
                                    branches: [
                                        {
                                            label: 'Sí',
                                            tone: 'yes',
                                            node: {
                                                type: 'process',
                                                title: 'Orden “Completado”',
                                                role: 'admin',
                                                desc: 'Se guarda la fecha de finalización.',
                                            },
                                        },
                                        {
                                            label: 'No',
                                            tone: 'no',
                                            node: {
                                                type: 'connector',
                                                title: 'Regresa a tareas pendientes',
                                                role: 'tecnico',
                                                desc: 'No se permite cerrar la orden.',
                                            },
                                        },
                                    ],
                                    next: {
                                        type: 'connector',
                                        title: 'Continúa en la fase 7 · Cierre y facturación',
                                        role: 'sistema',
                                    },
                                },
                            },
                        },
                    },
                },
            },
        },
    },
    {
        id: 'facturacion',
        title: 'Cierre administrativo y facturación',
        subtitle: 'Fase 7 · Expediente completo y factura',
        roles: ['admin', 'cobranza'],
        root: {
            type: 'connector',
            title: 'Llega de la fase 6',
            role: 'admin',
            next: {
                type: 'decision',
                title: '¿Expediente y pagos aplicados están completos?',
                role: 'admin',
                branches: [
                    {
                        label: 'Sí',
                        tone: 'yes',
                        node: {
                            type: 'document',
                            title: 'Facturar la orden',
                            role: 'admin',
                            desc: 'La orden pasa a estatus “Facturado”.',
                        },
                    },
                    {
                        label: 'No',
                        tone: 'no',
                        node: {
                            type: 'connector',
                            title: 'Regresa a Administración / Almacén',
                            role: 'admin',
                            desc: 'Falta documentación, evidencia o conciliación.',
                        },
                    },
                ],
                next: {
                    type: 'connector',
                    title: 'Continúa en la fase 8 · Cobranza',
                    role: 'sistema',
                },
            },
        },
    },
    {
        id: 'cobranza',
        title: 'Cobranza y pagos',
        subtitle: 'Fase 8 · Anticipo, cuotas y mora',
        roles: ['cobranza', 'cliente', 'admin'],
        root: {
            type: 'connector',
            title: 'Llega de la fase 7',
            role: 'cobranza',
            next: {
                type: 'process',
                title: 'Registrar anticipo y aplicar a cuotas',
                role: 'cobranza',
                desc: 'Método de pago, referencia y comprobante.',
                next: {
                    type: 'process',
                    title: 'Cobranza mensual de cuotas',
                    role: 'cobranza',
                    desc: 'Abonos en sucursal o desde el portal del cliente.',
                    next: {
                        type: 'decision',
                        title: '¿La cuota se pagó en la fecha?',
                        role: 'cliente',
                        branches: [
                            {
                                label: 'Sí',
                                tone: 'yes',
                                node: {
                                    type: 'note',
                                    title: 'Cuota “A tiempo” / “Pagado”',
                                    role: 'sistema',
                                    desc: 'Sin interés. Se actualiza el saldo.',
                                },
                            },
                            {
                                label: 'No',
                                tone: 'no',
                                node: {
                                    type: 'decision',
                                    title: '¿Días de atraso?',
                                    role: 'sistema',
                                    branches: [
                                        {
                                            label: '6 a 10 días',
                                            tone: 'warn',
                                            node: {
                                                type: 'process',
                                                title: 'Cuota “Extemporánea”',
                                                role: 'cobranza',
                                                desc: 'Recordatorio de pago al cliente.',
                                            },
                                        },
                                        {
                                            label: '11 días o más',
                                            tone: 'no',
                                            node: {
                                                type: 'process',
                                                title: 'Cuota “Incumplida” + interés moratorio',
                                                role: 'cobranza',
                                                desc: '10% mensual compuesto por día, después de 5 días de gracia.',
                                            },
                                        },
                                    ],
                                },
                            },
                        ],
                        next: {
                            type: 'decision',
                            title: '¿El saldo quedó liquidado?',
                            role: 'cobranza',
                            branches: [
                                {
                                    label: 'Sí',
                                    tone: 'yes',
                                    node: {
                                        type: 'document',
                                        title: 'Estado de cuenta al corriente',
                                        role: 'cobranza',
                                        desc: 'Cliente sin adeudo. Continúa la postventa.',
                                    },
                                },
                                {
                                    label: 'No',
                                    tone: 'no',
                                    node: {
                                        type: 'connector',
                                        title: 'Regresa a cobranza mensual',
                                        role: 'cobranza',
                                        desc: 'Sigue el seguimiento del saldo pendiente.',
                                    },
                                },
                            ],
                            next: {
                                type: 'connector',
                                title: 'Continúa en la fase 9 · Postventa',
                                role: 'sistema',
                            },
                        },
                    },
                },
            },
        },
    },
    {
        id: 'postventa',
        title: 'Postventa, garantía y mantenimiento',
        subtitle: 'Fase 9 · Tickets y mantenimientos',
        roles: ['postventa', 'tecnico', 'cliente'],
        root: {
            type: 'connector',
            title: 'Llega de la fase 8',
            role: 'postventa',
            next: {
                type: 'process',
                title: 'Cliente reporta falla · ticket “Abierto”',
                role: 'cliente',
                desc: 'Prioridad, descripción y orden de servicio relacionada.',
                next: {
                    type: 'process',
                    title: 'Diagnóstico del caso',
                    role: 'postventa',
                    desc: 'Ticket en “En Proceso”.',
                    next: {
                        type: 'decision',
                        title: '¿Requiere visita técnica?',
                        role: 'postventa',
                        branches: [
                            {
                                label: 'Sí',
                                tone: 'yes',
                                node: {
                                    type: 'process',
                                    title: 'Agendar visita u orden de garantía',
                                    role: 'tecnico',
                                    desc: 'Se reutiliza el flujo de visita técnica / orden de servicio.',
                                },
                            },
                            {
                                label: 'No',
                                tone: 'no',
                                node: {
                                    type: 'process',
                                    title: 'Resolver de forma remota',
                                    role: 'postventa',
                                    desc: 'Soporte telefónico o configuración a distancia.',
                                },
                            },
                        ],
                        next: {
                            type: 'document',
                            title: 'Documentar resolución',
                            role: 'postventa',
                            desc: 'Ticket “Resuelto” y después “Cerrado”.',
                            next: {
                                type: 'process',
                                title: 'Programar mantenimiento preventivo',
                                role: 'postventa',
                                desc: 'Programado → Realizado según frecuencia.',
                                next: {
                                    type: 'end',
                                    title: 'Fin del ciclo · cliente satisfecho',
                                    role: 'cliente',
                                    desc: 'Base para recompra, referidos y renovación.',
                                },
                            },
                        },
                    },
                },
            },
        },
    },
];

export const exceptionStage = {
    id: 'excepciones',
    title: 'Ramas de excepción y cancelaciones',
    subtitle: 'Cualquier fase puede terminar de forma anticipada',
    roles: ['ventas', 'admin', 'direccion'],
    root: {
        type: 'decision',
        title: '¿En qué punto se detiene el proceso?',
        role: 'direccion',
        branches: [
            {
                label: 'Visita rechazada',
                tone: 'no',
                node: {
                    type: 'end',
                    title: 'Sin visita técnica',
                    role: 'ventas',
                    desc: 'Motivo documentado; el prospecto queda en seguimiento comercial.',
                },
            },
            {
                label: 'Cotización no aceptada',
                tone: 'no',
                node: {
                    type: 'end',
                    title: 'Oportunidad cerrada',
                    role: 'ventas',
                    desc: 'Se conserva la visita y la propuesta para futuras campañas.',
                },
            },
            {
                label: 'Orden cancelada',
                tone: 'no',
                node: {
                    type: 'process',
                    title: 'Estatus “Cancelado”',
                    role: 'admin',
                    desc: 'Se libera inventario reservado, se detiene la cobranza y se notifica al cliente.',
                },
            },
            {
                label: 'Ticket escalado',
                tone: 'warn',
                node: {
                    type: 'process',
                    title: 'Escalar a Dirección',
                    role: 'direccion',
                    desc: 'Casos de garantía fuera de política o clientes clave.',
                },
            },
        ],
    },
};
