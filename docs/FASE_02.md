# Fase 2 · Pacientes, médicos referentes y catálogo clínico

Estado inicial de definición. La base es el merge 115c397 del PR #2. El alcance termina en la configuración de datos maestros. La captura de órdenes y resultados se trabajará en fases posteriores.

## Decisiones heredadas

- Cada paciente tiene un registro y un número de expediente correlativo permanente por organización, sin reinicios anuales. La búsqueda de identidad no concede acceso al historial clínico.
- El contenido del expediente se segmenta por servicio y sucursal. Aplicar los permisos del usuario y las excepciones del propietario ya aprobadas. El acceso técnico por sí solo no concede consulta clínica.
- La sucursal activa se valida en el servidor. Cada módulo tendrá su propio Resource de Filament 5 y usará los componentes predeterminados. La portada conserva solo la selección de sede y el resumen de módulos.
- Usar decimales para importes en GTQ y fechas UTC con presentación en Guatemala. Mantener archivos de trabajo y datos reales fuera del repositorio público.

## Orden de implementación y pruebas previstas

| Bloque | Cambios | Comprobación |
|---|---|---|
| Pacientes | Registro, búsqueda por nombre, apellidos o identificador, asignación transaccional de expediente y aviso de coincidencias | Dos sucursales comparten numeración. Una coincidencia no fusiona ni borra registros. La búsqueda no expone resultados. |
| Médicos referentes | Directorio y búsqueda. Relación con clínicas si se confirma | Crear, localizar y desactivar un referente sin perder vínculos previos. |
| Catálogos | Recursos separados para categorías, tipos de muestra, unidades, exámenes y perfiles | Rechazar códigos duplicados y componentes repetidos. Evitar el doble cobro al definir perfiles. |
| Definiciones | Versiones con vigencia, aprobación y parámetros ordenados. Admitir resultados cuantitativos, cualitativos, multiparámetro y adjuntos | Probar los cuatro formatos con datos ficticios. Un cambio futuro mantiene intacta la versión anterior. Rechazar la autoaprobación de operaciones críticas. |
| Tarifas | Precio ordinario y tarifa especial con vigencia y sede. Selección explícita autorizada con motivo mientras no haya horario aprobado | Rechazar una tarifa ajena, vencida o sin autorización. Preservar el precio histórico. |
| Carga inicial | Revisar los datos recibidos, validar referencias, formatos y duplicados antes de guardar | Informar errores por fila. Verificar que repetir una carga no duplique registros. |

## Información pendiente

Confirmar la fuente aprobada del catálogo, códigos, precios, perfiles, parámetros y referencias. Acordar los datos mínimos de identificación, permisos de corrección de duplicados, responsables de aprobación y reglas de tarifa nocturna. No completar valores clínicos ni económicos por inferencia.

La plantilla local es una ayuda para recopilar información. El esquema de importación se definirá al revisar la fuente real. Las pruebas de la Fase 1 constituyen la línea base y no validan todavía estos flujos.
