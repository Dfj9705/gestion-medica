<?php

return [
    'modules' => ['administration' => 'Administración', 'laboratory' => 'Laboratorio', 'hospital' => 'Sanatorio', 'pharmacy' => 'Farmacia'],
    'roles' => ['branch-admin' => 'Administrador de sucursal', 'reception' => 'Recepcionista', 'technician' => 'Técnico de laboratorio', 'reviewer' => 'Profesional revisor', 'cashier' => 'Cajero', 'inventory' => 'Encargado de inventario', 'doctor' => 'Médico', 'nursing' => 'Enfermería', 'pharmacist' => 'Farmacéutico'],
    'permissions' => [
        'branch.edit' => 'Editar datos de la sede',
        'staff.manage' => 'Gestionar personal local',
        'documents.read' => 'Consultar documentos',
        'documents.create' => 'Cargar documentos',
        'documents.export' => 'Exportar listado de documentos',
        'clinical.history' => 'Consultar historial clínico',
        'results.history' => 'Consultar resultados históricos',
        'finance.sales' => 'Consultar ventas',
        'finance.cash' => 'Consultar caja',
        'finance.expenses' => 'Consultar gastos',
        'finance.costs' => 'Consultar costos',
        'finance.profit' => 'Consultar ganancias',
        'finance.margin' => 'Consultar rentabilidad',
        'operations.approve' => 'Aprobar operaciones ajenas',
    ],
];
