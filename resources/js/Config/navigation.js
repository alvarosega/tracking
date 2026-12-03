/**
 * Configuración centralizada de navegación para el Panel de Supervisión.
 * Define la estructura de menú, rutas, iconos y submódulos.
 */
export const navigationConfig = {
  appName: 'MARHDIMACEA',
  badge: '',
  subtitle: 'Alvaro Sega',
  defaultRoute: 'supervisor.index',

  // Menú Principal de la Barra Lateral
  mainMenu: [
    {
      id: 'inicio',
      name: 'Panel General',
      shortName: 'Inicio',
      route: 'supervisor.index',
      componentPrefix: 'Supervisor/Index',
      icon: 'HomeIcon',
      description: 'Métricas clave y estado general'
    },
    {
      id: 'saneamiento',
      name: 'Saneamiento Padrón',
      shortName: 'Saneamiento',
      route: 'supervisor.saneamiento.visor',
      permissionModules: ['saneamiento', 'auditoria'],
      componentPrefix: ['Supervisor/Saneamiento', 'Supervisor/Auditoria'],
      icon: 'ShieldCheckIcon',
      badge: 'GIS/AUDIT',
      badgeColor: 'amber',
      description: 'Saneamiento del padrón, visor territorial y auditoría de ruteo',
      submodules: [
        {
          id: 'visor',
          module: 'saneamiento',
          name: 'Visor y Fronteras',
          route: 'supervisor.saneamiento.visor',
          component: 'Supervisor/Saneamiento/Visor',
          icon: 'MapPinIcon'
        },
        {
          id: 'cronologico',
          module: 'saneamiento',
          name: 'Ruteo Cronológico',
          route: 'supervisor.saneamiento.cronologico',
          component: 'Supervisor/Saneamiento/RuteoCronologico',
          icon: 'QueueListIcon'
        },
        {
          id: 'cercanos',
          module: 'saneamiento',
          name: 'Clientes Cercanos',
          route: 'supervisor.saneamiento.cercanos',
          component: 'Supervisor/Saneamiento/Cercanos',
          icon: 'RadarIcon'
        },
        {
          id: 'duplicados',
          module: 'saneamiento',
          name: 'Clientes Duplicados',
          route: 'supervisor.saneamiento.duplicados',
          component: 'Supervisor/Saneamiento/Duplicados',
          icon: 'UsersIcon'
        },
        {
          id: 'bd',
          module: 'saneamiento',
          name: 'Matriz Saneamiento BD',
          route: 'supervisor.saneamiento.bd',
          component: 'Supervisor/Saneamiento/Bd',
          icon: 'CircleStackIcon'
        },
        {
          id: 'pendientes',
          module: 'auditoria',
          name: 'Cambios Pendientes',
          route: 'supervisor.auditoria.pendientes',
          component: 'Supervisor/Auditoria/Pendientes',
          icon: 'ShieldCheckIcon'
        },
        {
          id: 'clientes',
          module: 'auditoria',
          name: 'Matriz de Cambios',
          route: 'supervisor.auditoria.clientes',
          component: 'Supervisor/Auditoria/Clientes',
          icon: 'UserGroupIcon'
        },
        {
          id: 'propuestas',
          module: 'saneamiento',
          name: 'Historial de Propuestas',
          route: 'supervisor.saneamiento.propuestas',
          component: 'Supervisor/Saneamiento/Propuestas',
          icon: 'ClipboardDocumentCheckIcon'
        }
      ]
    },
    {
      id: 'avance',
      name: 'Módulo Avance',
      shortName: 'Avance',
      route: 'supervisor.avance.cumplimiento',
      componentPrefix: 'Supervisor/Avance',
      icon: 'TrendingUpIcon',
      badge: 'MTD',
      badgeColor: 'blue',
      description: 'Cumplimiento de Metas y los 6 KPIs Estratégicos',
      submodules: [
        {
          id: 'cumplimiento',
          name: 'Avance KPIs',
          route: 'supervisor.avance.cumplimiento',
          component: 'Supervisor/Avance/Cumplimiento',
          icon: 'ChartBarIcon'
        },
        {
          id: 'historico-preventas',
          name: 'Preventas Históricas',
          route: 'supervisor.avance.historico-preventas',
          component: 'Supervisor/Avance/HistoricoPreventas',
          icon: 'ClockIcon'
        },
        {
          id: 'cluster',
          name: 'Cluster vs LY',
          route: 'supervisor.avance.cluster',
          component: 'Supervisor/Avance/Cluster',
          icon: 'CubeTransparentIcon'
        },
        {
          id: 'paretos',
          name: 'Paretos & Scoring',
          route: 'supervisor.avance.paretos',
          component: 'Supervisor/Avance/Paretos',
          icon: 'ChartPieIcon'
        },
        {
          id: 'entregas',
          name: 'Avance Entregas',
          route: 'supervisor.avance.entregas',
          component: 'Supervisor/Avance/Entregas',
          icon: 'TruckIcon'
        },
        {
          id: 'bpc',
          name: 'Sell Out y BPC',
          route: 'supervisor.avance.bpc',
          component: 'Supervisor/Avance/Bpc',
          icon: 'SparklesIcon'
        },
        {
          id: 'covers',
          name: 'Acumulado Covers',
          route: 'supervisor.avance.covers',
          component: 'Supervisor/Avance/Covers',
          icon: 'SparklesIcon'
        },
        {
          id: 'graficos',
          name: 'Gráficos de Avance',
          route: 'supervisor.avance.graficos',
          component: 'Supervisor/Avance/Graficos',
          icon: 'ChartPieIcon'
        }
      ]
    },
    {
      id: 'nexo',
      name: 'NEXO',
      shortName: 'NEXO',
      route: 'supervisor.nexo.coberturas-core',
      componentPrefix: 'Supervisor/Nexo',
      icon: 'Squares2X2Icon',
      badge: 'CORE',
      badgeColor: 'blue',
      description: 'Sugerido NEXO, Pizarra Unilever, Mapa Infaltable (PPA) y Mapa de Padrón',
      submodules: [
        {
          id: 'coberturas-core',
          name: 'Sugerido NEXO',
          route: 'supervisor.nexo.coberturas-core',
          component: 'Supervisor/Nexo/CoberturasCore',
          icon: 'ChartBarIcon'
        },
        {
          id: 'pizarra-preventas',
          name: 'Pizarra Unilever',
          route: 'supervisor.nexo.pizarra-preventas',
          component: 'Supervisor/Nexo/PizarraPreventas',
          icon: 'TableCellsIcon'
        },
        {
          id: 'mapa-infaltables',
          name: 'Mapa Infaltable (PPA)',
          route: 'supervisor.nexo.mapa-infaltables',
          component: 'Supervisor/Nexo/MapaInfaltables',
          icon: 'RadarIcon'
        },
        {
          id: 'mapa-padron',
          name: 'Mapa de Padrón',
          route: 'supervisor.nexo.mapa-padron',
          component: 'Supervisor/Nexo/MapaPadron',
          icon: 'MapPinIcon'
        }
      ]
    },
    {
      id: 'preventas',
      name: 'Módulo Preventa',
      shortName: 'Preventa',
      route: 'supervisor.preventas.cumplimiento',
      componentPrefix: 'Supervisor/Preventas',
      icon: 'ChartBarIcon',
      badge: '100 PTS',
      badgeColor: 'amber',
      description: 'Pizarra Unilever y Productos Heatmap',
      submodules: [
        {
          id: 'cumplimiento',
          name: 'Cumplimiento Unilever',
          route: 'supervisor.preventas.cumplimiento',
          component: 'Supervisor/Preventas/Cumplimiento',
          icon: 'ChartBarIcon'
        },
        {
          id: 'pizarra-visual',
          name: 'Pizarra Visual',
          route: 'supervisor.preventas.pizarra-visual',
          component: 'Supervisor/Preventas/PizarraVisual',
          icon: 'MapIcon'
        },
        {
          id: 'productos',
          name: 'Productos & Heatmap',
          route: 'supervisor.preventas.productos',
          component: 'Supervisor/Preventas/Productos',
          icon: 'TagIcon'
        },
        {
          id: 'entrega-preventas',
          name: 'Entrega Preventas',
          route: 'supervisor.preventas.entrega-preventas',
          component: 'Supervisor/Preventas/EntregaPreventas',
          icon: 'TruckIcon'
        }
      ]
    },
    {
      id: 'tracking',
      name: 'Tracking en Vivo & Visitas',
      shortName: 'Tracking & Visitas',
      route: 'supervisor.tracking.index',
      permissionModules: ['tracking', 'visitas'],
      componentPrefix: ['Supervisor/Tracking', 'Supervisor/Visitas'],
      icon: 'CrosshairIcon',
      badge: 'LIVE/FOTO',
      badgeColor: 'emerald',
      description: 'Telemetría GPS en tiempo real, patrones y auditoría fotográfica de visitas',
      submodules: [
        // Tracking GPS
        {
          id: 'vivo',
          module: 'tracking',
          name: 'Monitoreo en el Día',
          route: 'supervisor.tracking.index',
          component: 'Supervisor/Tracking/Index',
          icon: 'ActivityIcon',
          group: 'Tracking GPS'
        },
        {
          id: 'historico',
          module: 'tracking',
          name: 'Patrones Semanales',
          route: 'supervisor.tracking.historico',
          component: 'Supervisor/Tracking/Historico',
          icon: 'HistoryIcon',
          group: 'Tracking GPS'
        },

        // Auditoría Visitas
        {
          id: 'galeria',
          module: 'visitas',
          name: 'Galería Fotográfica',
          route: 'supervisor.visitas.index',
          component: 'Supervisor/Visitas/Index',
          icon: 'PhotoIcon',
          group: 'Auditoría Visitas'
        },
        {
          id: 'avance',
          module: 'visitas',
          name: 'Avance en Terreno',
          route: 'supervisor.visitas.avance',
          component: 'Supervisor/Visitas/Avance',
          icon: 'ChartBarIcon',
          group: 'Auditoría Visitas'
        }
      ]
    },
    {
      id: 'altas-ediciones',
      name: 'Altas & Ediciones',
      shortName: 'Altas / Modif.',
      route: 'supervisor.altas-ediciones.altas',
      componentPrefix: 'Supervisor/AltasEdiciones',
      icon: 'UserPlusIcon',
      description: 'Control de clientes creados o editados en ruta',
      submodules: [
        {
          id: 'altas',
          module: 'altas-ediciones',
          name: 'Nuevas Altas',
          route: 'supervisor.altas-ediciones.altas',
          component: 'Supervisor/AltasEdiciones/Index',
          icon: 'UserPlusIcon',
          group: 'Altas & Ediciones'
        },
        {
          id: 'modificaciones',
          module: 'altas-ediciones',
          name: 'Modificaciones',
          route: 'supervisor.altas-ediciones.modificaciones',
          component: 'Supervisor/AltasEdiciones/Index',
          icon: 'PencilSquareIcon',
          group: 'Altas & Ediciones'
        }
      ]
    },
    {
      id: 'jornadas',
      name: 'Jornadas, Horarios & Módulos',
      shortName: 'Jornadas & Horarios',
      route: 'supervisor.jornadas.index',
      permissionModules: ['jornadas', 'horarios', 'modulos'],
      componentPrefix: ['Supervisor/Jornadas', 'Supervisor/Horarios', 'Supervisor/DiasRuteo', 'Supervisor/PizarraFecha', 'Supervisor/StockVentana', 'Supervisor/Modulos'],
      icon: 'ClockIcon',
      badge: 'CONTROL',
      badgeColor: 'amber',
      description: 'Monitoreo de jornadas, configuración de turnos y control de módulos móviles',
      submodules: [
        // 1. Control de Jornadas
        {
          id: 'control',
          module: 'jornadas',
          name: 'Monitoreo de Jornadas',
          route: 'supervisor.jornadas.index',
          component: 'Supervisor/Jornadas',
          icon: 'ClockIcon',
          group: 'Control de Jornadas'
        },
        {
          id: 'cierre-masivo',
          module: 'jornadas',
          name: 'Cierre Remoto Masivo',
          route: 'supervisor.jornadas.index',
          component: 'Supervisor/Jornadas',
          icon: 'LockClosedIcon',
          group: 'Control de Jornadas'
        },

        // 2. Matriz de Horarios
        {
          id: 'matriz',
          module: 'horarios',
          name: 'Configuración de Turnos',
          route: 'supervisor.horarios.index',
          component: 'Supervisor/Horarios/Index',
          icon: 'CalendarIcon',
          group: 'Matriz de Horarios'
        },
        {
          id: 'activos',
          module: 'horarios',
          name: 'Jornadas en Curso',
          route: 'supervisor.horarios.index',
          component: 'Supervisor/Horarios/Index',
          icon: 'ActivityIcon',
          group: 'Matriz de Horarios'
        },
        {
          id: 'dias-ruteo',
          module: 'horarios',
          name: 'Días de Visita Ruteo',
          route: 'supervisor.dias-ruteo.index',
          component: 'Supervisor/DiasRuteo/Index',
          icon: 'CalendarDaysIcon',
          group: 'Matriz de Horarios'
        },
        {
          id: 'pizarra-fecha',
          module: 'horarios',
          name: 'Fecha Pizarra Móvil',
          route: 'supervisor.pizarra-fecha.index',
          component: 'Supervisor/PizarraFecha/Index',
          icon: 'ChartBarIcon',
          group: 'Matriz de Horarios'
        },

        // 3. Módulos & Ajustes
        {
          id: 'matriz',
          module: 'modulos',
          name: 'Matriz por Ruta',
          route: 'supervisor.modulos.index',
          component: 'Supervisor/Modulos/Index',
          icon: 'TableCellsIcon',
          group: 'Módulos & Ajustes'
        },
        {
          id: 'stock-ventana',
          module: 'modulos',
          name: 'Ventana Toma de Stock',
          route: 'supervisor.stock-ventana.index',
          component: 'Supervisor/StockVentana/Index',
          icon: 'ArchiveBoxIcon',
          group: 'Módulos & Ajustes'
        },
        {
          id: 'rechazos-ventana',
          module: 'modulos',
          name: 'Ventana Pedidos Rechazados',
          route: 'supervisor.rechazos-ventana.index',
          component: 'Supervisor/RechazosVentana/Index',
          icon: 'ExclamationTriangleIcon',
          group: 'Módulos & Ajustes'
        },
        {
          id: 'global',
          module: 'modulos',
          name: 'Ajustes Globales',
          route: 'supervisor.modulos.index',
          component: 'Supervisor/Modulos/Index',
          icon: 'AdjustmentsHorizontalIcon',
          group: 'Módulos & Ajustes'
        },
        {
          id: 'inventarios',
          module: 'modulos',
          name: 'Stock PDV',
          route: 'supervisor.modulos.index',
          component: 'Supervisor/Modulos/Index',
          icon: 'CubeIcon',
          group: 'Módulos & Ajustes'
        }
      ]
    },
    {
      id: 'ingesta',
      name: 'Centro de Ingesta',
      shortName: 'Ingesta',
      route: 'supervisor.ingesta.index',
      componentPrefix: 'Supervisor/Ingesta',
      icon: 'ArrowUpTrayIcon',
      badge: 'ETL',
      badgeColor: 'emerald',
      description: 'Carga, validación y versionado de datos operativos',
      submodules: [
        {
          id: 'dashboard',
          name: 'Centro de Ingesta',
          route: 'supervisor.ingesta.index',
          component: 'Supervisor/Ingesta/Index',
          icon: 'CircleStackIcon'
        },
        {
          id: 'ventas',
          name: 'Ventas Diarias',
          route: 'supervisor.ingesta.ventas',
          component: 'Supervisor/Ingesta/Upload',
          icon: 'ShoppingBagIcon'
        },
        {
          id: 'preventas',
          name: 'Preventas Intra-día',
          route: 'supervisor.ingesta.preventas',
          component: 'Supervisor/Ingesta/Upload',
          icon: 'DocumentTextIcon'
        },
        {
          id: 'ruteo',
          name: 'Plan de Ruteo',
          route: 'supervisor.ingesta.ruteo',
          component: 'Supervisor/Ingesta/Upload',
          icon: 'MapIcon'
        },
        {
          id: 'visitas',
          name: 'Visitas Operativas',
          route: 'supervisor.ingesta.visitas',
          component: 'Supervisor/Ingesta/Upload',
          icon: 'CameraIcon'
        },
        {
          id: 'inventario',
          name: 'Stock Actual',
          route: 'supervisor.ingesta.inventario',
          component: 'Supervisor/Ingesta/Upload',
          icon: 'CubeIcon'
        },
        {
          id: 'cancelados',
          name: 'Preventas Canceladas',
          route: 'supervisor.ingesta.cancelados',
          component: 'Supervisor/Ingesta/Cancelados',
          icon: 'ExclamationTriangleIcon'
        },
        {
          id: 'snapshots',
          name: 'Snapshots Ruteo',
          route: 'supervisor.ingesta.snapshots',
          component: 'Supervisor/Ingesta/Snapshots',
          icon: 'ArchiveBoxIcon'
        }
      ]
    },
    {
      id: 'admin-permisos',
      name: 'Permisos Supervisores',
      shortName: 'Permisos',
      route: 'supervisor.admin.permisos.index',
      componentPrefix: 'Supervisor/Admin',
      icon: 'KeyIcon',
      badge: 'SUPERADMIN',
      badgeColor: 'purple',
      description: 'Gestión y control de acceso a módulos por supervisor y administración de usuarios',
      superAdminOnly: true,
      submodules: [
        {
          id: 'permisos',
          name: 'Permisos Supervisores',
          route: 'supervisor.admin.permisos.index',
          component: 'Supervisor/Admin/Permisos',
          icon: 'KeyIcon'
        },
        {
          id: 'usuarios',
          name: 'Administración de Usuarios',
          route: 'supervisor.admin.usuarios.index',
          component: 'Supervisor/Admin/Usuarios',
          icon: 'UserGroupIcon'
        }
      ]
    }
  ],

  // Accesos Rápidos
  quickLinks: [
    { label: 'Cumplimiento Unilever', route: 'supervisor.preventas.cumplimiento' },
    { label: 'Tracking Activo', route: 'supervisor.tracking.index' },
    { label: 'Matriz Horarios', route: 'supervisor.horarios.index' },
    { label: 'Cierre de Turnos', route: 'supervisor.jornadas.index' }
  ]
};

export const preventasSubTabs = [
  { id: 'cumplimiento', name: 'Cumplimiento Unilever', route: 'supervisor.preventas.cumplimiento' },
  { id: 'pizarra-visual', name: 'Pizarra Visual', route: 'supervisor.preventas.pizarra-visual' },
  { id: 'productos', name: 'Productos & Heatmap', route: 'supervisor.preventas.productos' },
  { id: 'entrega-preventas', name: 'Entrega Preventas', route: 'supervisor.preventas.entrega-preventas' }
];

export const auditoriaSubTabs = [
  { id: 'pendientes', module: 'auditoria', name: 'Cambios Pendientes', route: 'supervisor.auditoria.pendientes' },
  { id: 'clientes', module: 'auditoria', name: 'Matriz de Cambios', route: 'supervisor.auditoria.clientes' }
];

export const saneamientoSubTabs = [
  { id: 'visor', module: 'saneamiento', name: 'Visor y Fronteras', route: 'supervisor.saneamiento.visor' },
  { id: 'cronologico', module: 'saneamiento', name: 'Ruteo Cronológico', route: 'supervisor.saneamiento.cronologico' },
  { id: 'cercanos', module: 'saneamiento', name: 'Clientes Cercanos', route: 'supervisor.saneamiento.cercanos' },
  { id: 'duplicados', module: 'saneamiento', name: 'Clientes Duplicados', route: 'supervisor.saneamiento.duplicados' },
  { id: 'bd', module: 'saneamiento', name: 'Matriz Saneamiento BD', route: 'supervisor.saneamiento.bd' },
  { id: 'pendientes', module: 'auditoria', name: 'Cambios Pendientes', route: 'supervisor.auditoria.pendientes' },
  { id: 'clientes', module: 'auditoria', name: 'Matriz de Cambios', route: 'supervisor.auditoria.clientes' },
  { id: 'propuestas', module: 'saneamiento', name: 'Historial de Propuestas', route: 'supervisor.saneamiento.propuestas' }
];

export const ruteoSubTabs = [];

export const altasEdicionesSubTabs = [
  { id: 'altas', module: 'altas-ediciones', name: 'Nuevas Altas', route: 'supervisor.altas-ediciones.altas' },
  { id: 'modificaciones', module: 'altas-ediciones', name: 'Modificaciones', route: 'supervisor.altas-ediciones.modificaciones' }
];

export const auditoriaSaneamientoSubTabs = saneamientoSubTabs;

export const trackingSubTabs = [
  { id: 'vivo', module: 'tracking', name: 'Monitoreo en el Día', route: 'supervisor.tracking.index' },
  { id: 'historico', module: 'tracking', name: 'Patrones Semanales', route: 'supervisor.tracking.historico' }
];

export const visitasSubTabs = [
  { id: 'galeria', module: 'visitas', name: 'Galería Fotográfica', route: 'supervisor.visitas.index' },
  { id: 'avance', module: 'visitas', name: 'Avance en Terreno', route: 'supervisor.visitas.avance' }
];

export const trackingVisitasSubTabs = [
  ...trackingSubTabs,
  ...visitasSubTabs
];

export const jornadasHorariosModulosTabs = [
  { id: 'jornadas', module: 'jornadas', name: 'Control de Jornadas', route: 'supervisor.jornadas.index', icon: 'ClockIcon', componentPrefix: 'Supervisor/Jornadas' },
  { id: 'horarios', module: 'horarios', name: 'Matriz de Horarios', route: 'supervisor.horarios.index', icon: 'CalendarIcon', componentPrefix: 'Supervisor/Horarios' },
  { id: 'dias-ruteo', module: 'horarios', name: 'Días de Visita', route: 'supervisor.dias-ruteo.index', icon: 'CalendarDaysIcon', componentPrefix: 'Supervisor/DiasRuteo' },
  { id: 'pizarra-fecha', module: 'horarios', name: 'Fecha Pizarra', route: 'supervisor.pizarra-fecha.index', icon: 'ChartBarIcon', componentPrefix: 'Supervisor/PizarraFecha' },
  { id: 'stock-ventana', module: 'modulos', name: 'Toma de Stock', route: 'supervisor.stock-ventana.index', icon: 'ArchiveBoxIcon', componentPrefix: 'Supervisor/StockVentana' },
  { id: 'rechazos-ventana', module: 'modulos', name: 'Pedidos Rechazados', route: 'supervisor.rechazos-ventana.index', icon: 'ExclamationTriangleIcon', componentPrefix: 'Supervisor/RechazosVentana' },
  { id: 'modulos', module: 'modulos', name: 'Módulos & Ajustes', route: 'supervisor.modulos.index', icon: 'AdjustmentsHorizontalIcon', componentPrefix: 'Supervisor/Modulos' },
];

export const ingestaSubTabs = [
  { id: 'dashboard', name: 'Centro de Ingesta', route: 'supervisor.ingesta.index' },
  { id: 'ventas', name: 'Ventas Diarias', route: 'supervisor.ingesta.ventas' },
  { id: 'preventas', name: 'Preventas Intra-día', route: 'supervisor.ingesta.preventas' },
  { id: 'ruteo', name: 'Plan de Ruteo', route: 'supervisor.ingesta.ruteo' },
  { id: 'visitas', name: 'Visitas Operativas', route: 'supervisor.ingesta.visitas' },
  { id: 'inventario', name: 'Stock Actual', route: 'supervisor.ingesta.inventario' },
  { id: 'cancelados', name: 'Cancelados', route: 'supervisor.ingesta.cancelados' },
  { id: 'snapshots', name: 'Snapshots Ruteo', route: 'supervisor.ingesta.snapshots' }
];

