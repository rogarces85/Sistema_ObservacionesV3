<?php
/**
 * Clase Observation
 * Manejo de observaciones REM y historial
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Notification.php';
require_once __DIR__ . '/../config/constants.php';

class Observation
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Obtener todas las observaciones con filtros
     */
    public function getAll($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT o.*, 
                e.nombre as establecimiento, 
                e.nombre_corto,
                e.codigo_establecimiento,
                c.nombre as comuna,
                c.codigo_comuna,
                ur.nombre_completo as nombre_registro,
                us.nombre_completo as nombre_supervisor
                FROM observaciones o
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id
                INNER JOIN comunas c ON e.comuna_id = c.id
                INNER JOIN usuarios ur ON o.usuario_registro_id = ur.id
                LEFT JOIN usuarios us ON o.usuario_supervisor_id = us.id
                WHERE o.anio = ?";

        $params = [$year];

        // Si es registrador, solo ver sus propias observaciones
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }

        $sql .= " ORDER BY o.fecha_registro DESC";

        return $this->db->query($sql, $params);
    }

    /**
     * Obtener observación por ID
     */
    public function getById($id)
    {
        $sql = "SELECT o.*, 
                e.nombre as establecimiento, 
                e.nombre_corto,
                e.codigo_establecimiento,
                c.nombre as comuna,
                c.codigo_comuna,
                c.id as comuna_id,
                ur.nombre_completo as nombre_registro,
                us.nombre_completo as nombre_supervisor
                FROM observaciones o
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id
                INNER JOIN comunas c ON e.comuna_id = c.id
                INNER JOIN usuarios ur ON o.usuario_registro_id = ur.id
                LEFT JOIN usuarios us ON o.usuario_supervisor_id = us.id
                WHERE o.id = ?";

        return $this->db->queryOne($sql, [$id]);
    }

    /**
     * Crear nueva observación
     */
    public function create($data)
    {
        $sql = "INSERT INTO observaciones 
                (anio, mes, establecimiento_id, codigo_serie, codigo_hoja, tipo_error, 
                detalle_observacion, plazo_entrega, usa_validador, usuario_registro_id, estado_actual,
                respuesta_establecimiento, clasificacion, detalle_error)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $params = [
            $data['anio'],
            $data['mes'],
            $data['establecimiento_id'],
            $data['codigo_serie'],
            $data['codigo_hoja'],
            $data['tipo_error'],
            $data['detalle_observacion'],
            $data['plazo_entrega'],
            $data['usa_validador'],
            $data['usuario_registro_id'],
            $data['estado_actual'] ?? ESTADO_PENDIENTE,
            $data['respuesta_establecimiento'] ?? null,
            $data['clasificacion'] ?? null,
            $data['detalle_error'] ?? null
        ];

        try {
            $this->db->execute($sql, $params);
            $newId = $this->db->lastInsertId();

            // Registrar en el historial
            $this->addHistorial($newId, '', ESTADO_PENDIENTE, $data['usuario_registro_id'], 'Registro inicial');

            return $newId;
        } catch (Exception $e) {
            error_log("Error al crear observación: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Actualizar observación
     */
    public function update($id, $data, $userId)
    {
        // Obtener estado anterior
        $obsAnterior = $this->getById($id);

        $fields = [];
        $params = [];

        // Campos actualizables
        $allowedFields = [
            'mes',
            'establecimiento_id',
            'codigo_serie',
            'codigo_hoja',
            'tipo_error',
            'detalle_observacion',
            'plazo_entrega',
            'usa_validador',
            'estado_actual',
            'clasificacion',
            'usuario_supervisor_id',
            'respuesta_establecimiento',
            'detalle_error'
        ];

        foreach ($allowedFields as $field) {
            if (isset($data[$field])) {
                $fields[] = "{$field} = ?";
                $params[] = $data[$field];
            }
        }

        if (empty($fields)) {
            return false;
        }

        // Si se actualiza el estado, registrar fecha de revisión
        if (isset($data['estado_actual']) && $data['estado_actual'] !== $obsAnterior['estado_actual']) {
            $fields[] = "fecha_revision = NOW()";

            // Registrar en historial
            $comentario = $data['clasificacion'] ?? 'Cambio de estado';
            $this->addHistorial($id, $obsAnterior['estado_actual'], $data['estado_actual'], $userId, $comentario);
        }

        $params[] = $id;
        $sql = "UPDATE observaciones SET " . implode(', ', $fields) . " WHERE id = ?";

        try {
            return $this->db->execute($sql, $params);
        } catch (Exception $e) {
            error_log("Error al actualizar observación: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener historial de una observación
     */
    public function getHistorial($observacionId)
    {
        $sql = "SELECT h.*, u.nombre_completo as usuario_nombre
                FROM historial_estados h
                INNER JOIN usuarios u ON h.usuario_id = u.id
                WHERE h.observacion_id = ?
                ORDER BY h.fecha_cambio DESC";

        return $this->db->query($sql, [$observacionId]);
    }

    /**
     * Agregar entrada al historial
     */
    private function addHistorial($observacionId, $estadoAnterior, $estadoNuevo, $usuarioId, $comentario = '')
    {
        $sql = "INSERT INTO historial_estados 
                (observacion_id, estado_anterior, estado_nuevo, usuario_id, comentario)
                VALUES (?, ?, ?, ?, ?)";

        try {
            return $this->db->execute($sql, [$observacionId, $estadoAnterior, $estadoNuevo, $usuarioId, $comentario]);
        } catch (Exception $e) {
            error_log("Error al registrar historial: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener estadísticas para dashboard
     */
    public function getStats($year, $userId = null, $userRole = null)
    {
        $where = "WHERE o.anio = ?";
        $params = [$year];

        if ($userRole === ROL_REGISTRADOR && $userId) {
            $where .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }

        // Total por estado
        $sql = "SELECT estado_actual, COUNT(*) as total
                FROM observaciones o
                {$where}
                GROUP BY estado_actual";

        $estadoStats = $this->db->query($sql, $params);

        // Total por mes
        $sql = "SELECT mes, COUNT(*) as total
                FROM observaciones o
                {$where}
                GROUP BY mes";

        $mesStats = $this->db->query($sql, $params);

        // Total por tipo de error
        $sql = "SELECT tipo_error, COUNT(*) as total
                FROM observaciones o
                {$where}
                GROUP BY tipo_error
                ORDER BY total DESC
                LIMIT 10";

        $tipoErrorStats = $this->db->query($sql, $params);

        // Total general
        $sql = "SELECT COUNT(*) as total FROM observaciones o {$where}";
        $totalGeneral = $this->db->queryOne($sql, $params);

        return [
            'total' => $totalGeneral['total'] ?? 0,
            'por_estado' => $estadoStats,
            'por_mes' => $mesStats,
            'por_tipo_error' => $tipoErrorStats
        ];
    }

    /**
     * Actualizar estado de observación (para supervisores)
     */
    public function updateStatus($id, $newStatus, $supervisorId, $comment = null, $extraData = [])
    {
        // Obtener estado anterior
        $obs = $this->getById($id);
        if (!$obs) {
            return false;
        }

        $fields = ["estado_actual = ?", "usuario_supervisor_id = ?", "fecha_revision = NOW()"];
        $params = [$newStatus, $supervisorId];

        if (!empty($extraData['clasificacion'])) {
            $fields[] = "clasificacion = ?";
            $params[] = $extraData['clasificacion'];
        }
        if (isset($extraData['detalle_error'])) {
            $fields[] = "detalle_error = ?";
            $params[] = $extraData['detalle_error'];
        }
        if (!empty($extraData['tipo_error'])) {
            $fields[] = "tipo_error = ?";
            $params[] = $extraData['tipo_error'];
        }

        $params[] = $id;
        $sql = "UPDATE observaciones SET " . implode(', ', $fields) . " WHERE id = ?";

        try {
            $result = $this->db->execute($sql, $params);

            if ($result) {
                // Registrar en historial
                $this->addHistorial($id, $obs['estado_actual'], $newStatus, $supervisorId, $comment ?? 'Cambio de estado');
                if ((int)$obs['usuario_registro_id'] !== (int)$supervisorId) {
                    $notifications = new Notification();
                    $notifications->create(
                        $obs['usuario_registro_id'],
                        'observacion_estado',
                        'Observación actualizada',
                        'La observación #' . $id . ' cambió de ' . $obs['estado_actual'] . ' a ' . $newStatus . '.',
                        '?page=observaciones'
                    );
                }
            }

            return $result;
        } catch (Exception $e) {
            error_log("Error al actualizar estado: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Actualizar estado de múltiples observaciones (operación masiva)
     */
    public function bulkUpdateStatus($ids, $newStatus, $supervisorId, $comment = null)
    {
        if (empty($ids) || !is_array($ids)) {
            return false;
        }

        $successCount = 0;
        foreach ($ids as $id) {
            if ($this->updateStatus($id, $newStatus, $supervisorId, $comment)) {
                $successCount++;
            }
        }

        return $successCount;
    }

    /**
     * Obtener observaciones con filtros (para supervisión)
     */
    public function getWithFilters($filters = [])
    {
        $sql = "SELECT o.*, 
                e.nombre as establecimiento, 
                e.nombre_corto,
                c.nombre as comuna,
                ur.nombre_completo as nombre_registro,
                us.nombre_completo as nombre_supervisor
                FROM observaciones o
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id
                INNER JOIN comunas c ON e.comuna_id = c.id
                INNER JOIN usuarios ur ON o.usuario_registro_id = ur.id
                LEFT JOIN usuarios us ON o.usuario_supervisor_id = us.id
                WHERE 1=1";

        $params = [];

        // Filtrar por año
        if (!empty($filters['anio'])) {
            $sql .= " AND o.anio = ?";
            $params[] = $filters['anio'];
        }

        // Filtrar por mes
        if (!empty($filters['mes'])) {
            $sql .= " AND o.mes = ?";
            $params[] = $filters['mes'];
        }

        // Filtrar por estado
        if (!empty($filters['estado'])) {
            $sql .= " AND o.estado_actual = ?";
            $params[] = $filters['estado'];
        }

        // Filtrar por establecimiento
        if (!empty($filters['establecimiento_id'])) {
            $sql .= " AND o.establecimiento_id = ?";
            $params[] = $filters['establecimiento_id'];
        }

        // Filtrar por registrador
        if (!empty($filters['usuario_registro_id'])) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $filters['usuario_registro_id'];
        }

        // Búsqueda de texto
        if (!empty($filters['busqueda'])) {
            $sql .= " AND (o.detalle_observacion LIKE ? OR o.tipo_error LIKE ?)";
            $searchTerm = '%' . $filters['busqueda'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        $sql .= " ORDER BY o.fecha_registro DESC";

        // Paginación
        if (!empty($filters['limit'])) {
            $sql .= " LIMIT ?";
            $params[] = (int) $filters['limit'];

            if (!empty($filters['offset'])) {
                $sql .= " OFFSET ?";
                $params[] = (int) $filters['offset'];
            }
        }

        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: observaciones agrupadas por mes
     */
    public function reportePorMes($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT o.mes, COUNT(*) as total 
                FROM observaciones o 
                WHERE o.anio = ?";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY o.mes ORDER BY FIELD(o.mes, 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre')";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: observaciones agrupadas por establecimiento
     */
    public function reportePorEstablecimiento($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT e.id, e.nombre, e.nombre_corto, COUNT(*) as total 
                FROM observaciones o 
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id 
                WHERE o.anio = ?";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY e.id, e.nombre, e.nombre_corto ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: observaciones agrupadas por comuna
     */
    public function reportePorComuna($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT c.id, c.nombre, COUNT(*) as total 
                FROM observaciones o 
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id 
                INNER JOIN comunas c ON e.comuna_id = c.id 
                WHERE o.anio = ?";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY c.id, c.nombre ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: observaciones agrupadas por serie REM
     */
    public function reportePorSerie($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT o.codigo_serie, COUNT(*) as total 
                FROM observaciones o 
                WHERE o.anio = ? AND o.codigo_serie IS NOT NULL AND o.codigo_serie != ''";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY o.codigo_serie ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: observaciones por plazo de entrega
     */
    public function reportePorPlazo($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT o.plazo_entrega, COUNT(*) as total 
                FROM observaciones o 
                WHERE o.anio = ? AND o.plazo_entrega IS NOT NULL AND o.plazo_entrega != ''";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY o.plazo_entrega";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: observaciones por uso de validador
     */
    public function reportePorValidador($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT o.usa_validador, COUNT(*) as total 
                FROM observaciones o 
                WHERE o.anio = ? AND o.usa_validador IS NOT NULL AND o.usa_validador != ''";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY o.usa_validador";
        return $this->db->query($sql, $params);
    }

    /**
     * GRUPO A: Reportes de Errores (tipo_error = 'ERROR')
     */
    public function reporteErroresPorMes($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT o.mes, COUNT(*) as total 
                FROM observaciones o 
                WHERE o.anio = ? AND o.tipo_error = 'ERROR'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY o.mes ORDER BY FIELD(o.mes, 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre')";
        return $this->db->query($sql, $params);
    }

    public function reporteErroresPorEstablecimiento($year, $userId = null, $userRole = null, $meses = [], $comunaIds = [], $establecimientoId = null)
    {
        $sql = "SELECT e.id, e.nombre, e.nombre_corto, COUNT(*) as total 
                FROM observaciones o 
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id 
                WHERE o.anio = ? AND o.tipo_error = 'ERROR'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        if (!empty($meses)) {
            $placeholders = implode(',', array_fill(0, count($meses), '?'));
            $sql .= " AND o.mes IN ($placeholders)";
            $params = array_merge($params, $meses);
        }
        if (!empty($comunaIds)) {
            $placeholders = implode(',', array_fill(0, count($comunaIds), '?'));
            $sql .= " AND e.comuna_id IN ($placeholders)";
            $params = array_merge($params, $comunaIds);
        }
        if ($establecimientoId) {
            $sql .= " AND o.establecimiento_id = ?";
            $params[] = $establecimientoId;
        }
        $sql .= " GROUP BY e.id, e.nombre, e.nombre_corto ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    public function reporteErroresPorComuna($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT c.id, c.nombre, COUNT(*) as total 
                FROM observaciones o 
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id 
                INNER JOIN comunas c ON e.comuna_id = c.id 
                WHERE o.anio = ? AND o.tipo_error = 'ERROR'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY c.id, c.nombre ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * GRUPO B: Reportes Fuera de Plazo
     */
    public function reporteFueraPlazoPorMes($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT o.mes, COUNT(*) as total 
                FROM observaciones o 
                WHERE o.anio = ? AND o.plazo_entrega = 'fuera_plazo'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY o.mes ORDER BY FIELD(o.mes, 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre')";
        return $this->db->query($sql, $params);
    }

    public function reporteFueraPlazoPorEstablecimiento($year, $userId = null, $userRole = null, $meses = [], $comunaIds = [], $establecimientoId = null)
    {
        $sql = "SELECT e.id, e.nombre, e.nombre_corto, COUNT(*) as total 
                FROM observaciones o 
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id 
                WHERE o.anio = ? AND o.plazo_entrega = 'fuera_plazo'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        if (!empty($meses)) {
            $placeholders = implode(',', array_fill(0, count($meses), '?'));
            $sql .= " AND o.mes IN ($placeholders)";
            $params = array_merge($params, $meses);
        }
        if (!empty($comunaIds)) {
            $placeholders = implode(',', array_fill(0, count($comunaIds), '?'));
            $sql .= " AND e.comuna_id IN ($placeholders)";
            $params = array_merge($params, $comunaIds);
        }
        if ($establecimientoId) {
            $sql .= " AND o.establecimiento_id = ?";
            $params[] = $establecimientoId;
        }
        $sql .= " GROUP BY e.id, e.nombre, e.nombre_corto ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    public function reporteFueraPlazoPorComuna($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT c.id, c.nombre, COUNT(*) as total 
                FROM observaciones o 
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id 
                INNER JOIN comunas c ON e.comuna_id = c.id 
                WHERE o.anio = ? AND o.plazo_entrega = 'fuera_plazo'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY c.id, c.nombre ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * GRUPO C: Reportes de Uso del Validador
     */
    public function reporteValidadorPorMes($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT o.mes, COUNT(*) as total 
                FROM observaciones o 
                WHERE o.anio = ? AND o.usa_validador = 'si'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY o.mes ORDER BY FIELD(o.mes, 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre')";
        return $this->db->query($sql, $params);
    }

    public function reporteValidadorPorEstablecimiento($year, $userId = null, $userRole = null, $meses = [], $comunaIds = [], $establecimientoId = null)
    {
        $sql = "SELECT e.id, e.nombre, e.nombre_corto, COUNT(*) as total 
                FROM observaciones o 
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id 
                WHERE o.anio = ? AND o.usa_validador = 'si'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        if (!empty($meses)) {
            $placeholders = implode(',', array_fill(0, count($meses), '?'));
            $sql .= " AND o.mes IN ($placeholders)";
            $params = array_merge($params, $meses);
        }
        if (!empty($comunaIds)) {
            $placeholders = implode(',', array_fill(0, count($comunaIds), '?'));
            $sql .= " AND e.comuna_id IN ($placeholders)";
            $params = array_merge($params, $comunaIds);
        }
        if ($establecimientoId) {
            $sql .= " AND o.establecimiento_id = ?";
            $params[] = $establecimientoId;
        }
        $sql .= " GROUP BY e.id, e.nombre, e.nombre_corto ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    public function reporteValidadorPorComuna($year, $userId = null, $userRole = null)
    {
        $sql = "SELECT c.id, c.nombre, COUNT(*) as total 
                FROM observaciones o 
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id 
                INNER JOIN comunas c ON e.comuna_id = c.id 
                WHERE o.anio = ? AND o.usa_validador = 'si'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " GROUP BY c.id, c.nombre ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * GRUPO D: Reporte por Serie REM × Tipo Error
     */
    public function reportePorSerieDetalle($year, $userId = null, $userRole = null, $meses = [], $comunaIds = [], $establecimientoId = null)
    {
        $sql = "SELECT o.codigo_serie, o.tipo_error, COUNT(*) as total
                FROM observaciones o
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id
                WHERE o.anio = ? AND o.codigo_serie IS NOT NULL AND o.codigo_serie != '' AND o.tipo_error != 'S/OBSERVACION'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        if (!empty($meses)) {
            $placeholders = implode(',', array_fill(0, count($meses), '?'));
            $sql .= " AND o.mes IN ($placeholders)";
            $params = array_merge($params, $meses);
        }
        if (!empty($comunaIds)) {
            $placeholders = implode(',', array_fill(0, count($comunaIds), '?'));
            $sql .= " AND e.comuna_id IN ($placeholders)";
            $params = array_merge($params, $comunaIds);
        }
        if ($establecimientoId) {
            $sql .= " AND o.establecimiento_id = ?";
            $params[] = $establecimientoId;
        }
        $sql .= " GROUP BY o.codigo_serie, o.tipo_error ORDER BY o.codigo_serie, total DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * GRUPO D: Reporte por Hoja REM × Descripción
     */
    public function reportePorHojaDetalle($year, $userId = null, $userRole = null, $meses = [], $comunaIds = [], $establecimientoId = null)
    {
        $sql = "SELECT o.codigo_hoja, o.tipo_error, o.detalle_observacion, COUNT(*) as total
                FROM observaciones o
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id
                WHERE o.anio = ? AND o.codigo_hoja IS NOT NULL AND o.codigo_hoja != '' AND o.tipo_error != 'S/OBSERVACION'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        if (!empty($meses)) {
            $placeholders = implode(',', array_fill(0, count($meses), '?'));
            $sql .= " AND o.mes IN ($placeholders)";
            $params = array_merge($params, $meses);
        }
        if (!empty($comunaIds)) {
            $placeholders = implode(',', array_fill(0, count($comunaIds), '?'));
            $sql .= " AND e.comuna_id IN ($placeholders)";
            $params = array_merge($params, $comunaIds);
        }
        if ($establecimientoId) {
            $sql .= " AND o.establecimiento_id = ?";
            $params[] = $establecimientoId;
        }
        $sql .= " GROUP BY o.codigo_hoja, o.tipo_error ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte detallado para PDF (jerárquico: comuna → establecimiento → mes)
     */
    public function reporteDetalladoPDF($filters = [], $userId = null, $userRole = null)
    {
        $sql = "SELECT 
                    c.nombre as comuna,
                    e.nombre as establecimiento,
                    e.nombre_corto,
                    o.mes,
                    o.codigo_serie,
                    o.codigo_hoja,
                    o.tipo_error,
                    o.detalle_observacion,
                    o.plazo_entrega,
                    o.usa_validador,
                    o.estado_actual,
                    o.clasificacion,
                    o.detalle_error,
                    o.fecha_registro,
                    ur.nombre_completo as registrador,
                    us.nombre_completo as supervisor
                FROM observaciones o
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id
                INNER JOIN comunas c ON e.comuna_id = c.id
                INNER JOIN usuarios ur ON o.usuario_registro_id = ur.id
                LEFT JOIN usuarios us ON o.usuario_supervisor_id = us.id
                WHERE 1=1";
        $params = [];

        if (!empty($filters['anio'])) {
            $sql .= " AND o.anio = ?";
            $params[] = $filters['anio'];
        }
        if (!empty($filters['comuna_id'])) {
            $sql .= " AND c.id = ?";
            $params[] = $filters['comuna_id'];
        }
        if (!empty($filters['establecimiento_id'])) {
            $sql .= " AND e.id = ?";
            $params[] = $filters['establecimiento_id'];
        }
        if (!empty($filters['mes'])) {
            $sql .= " AND o.mes = ?";
            $params[] = $filters['mes'];
        }
        if (!empty($filters['estado'])) {
            $sql .= " AND o.estado_actual = ?";
            $params[] = $filters['estado'];
        }
        if (!empty($filters['tipo_error'])) {
            $sql .= " AND o.tipo_error = ?";
            $params[] = $filters['tipo_error'];
        }

        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }

        $sql .= " ORDER BY c.nombre, e.nombre, FIELD(o.mes, 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'), o.fecha_registro";

        return $this->db->query($sql, $params);
    }

    /**
     * Obtener lista de comunas para filtros
     */
    public function getComunasConDatos($year = null, $userId = null, $userRole = null)
    {
        $sql = "SELECT DISTINCT c.id, c.nombre 
                FROM observaciones o
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id
                INNER JOIN comunas c ON e.comuna_id = c.id
                WHERE 1=1";
        $params = [];
        if ($year) {
            $sql .= " AND o.anio = ?";
            $params[] = $year;
        }
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " ORDER BY c.nombre";
        return $this->db->query($sql, $params);
    }

    /**
     * Obtener lista de establecimientos para filtros
     */
    public function getEstablecimientosConDatos($year = null, $comunaId = null, $userId = null, $userRole = null)
    {
        $sql = "SELECT DISTINCT e.id, e.nombre, e.nombre_corto, e.comuna_id
                FROM observaciones o
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id
                WHERE 1=1";
        $params = [];
        if ($year) {
            $sql .= " AND o.anio = ?";
            $params[] = $year;
        }
        if ($comunaId) {
            $sql .= " AND e.comuna_id = ?";
            $params[] = $comunaId;
        }
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        $sql .= " ORDER BY e.nombre";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: No usa validador por establecimiento
     */
    public function reporteNoValidadorPorEstablecimiento($year, $userId = null, $userRole = null, $meses = [], $comunaIds = [], $establecimientoId = null)
    {
        $sql = "SELECT e.id, e.nombre, e.nombre_corto, COUNT(*) as total 
                FROM observaciones o 
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id 
                WHERE o.anio = ? AND o.usa_validador = 'no'";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        if (!empty($meses)) {
            $placeholders = implode(',', array_fill(0, count($meses), '?'));
            $sql .= " AND o.mes IN ($placeholders)";
            $params = array_merge($params, $meses);
        }
        if (!empty($comunaIds)) {
            $placeholders = implode(',', array_fill(0, count($comunaIds), '?'));
            $sql .= " AND e.comuna_id IN ($placeholders)";
            $params = array_merge($params, $comunaIds);
        }
        if ($establecimientoId) {
            $sql .= " AND o.establecimiento_id = ?";
            $params[] = $establecimientoId;
        }
        $sql .= " GROUP BY e.id, e.nombre, e.nombre_corto ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: Errores por Serie REM (solo tipo_error = 'ERROR')
     */
    public function reporteErroresPorSerie($year, $userId = null, $userRole = null, $meses = [], $comunaIds = [], $establecimientoId = null)
    {
        $sql = "SELECT o.codigo_serie, COUNT(*) as total 
                FROM observaciones o 
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id 
                WHERE o.anio = ? AND o.tipo_error = 'ERROR' AND o.codigo_serie IS NOT NULL AND o.codigo_serie != ''";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        if (!empty($meses)) {
            $placeholders = implode(',', array_fill(0, count($meses), '?'));
            $sql .= " AND o.mes IN ($placeholders)";
            $params = array_merge($params, $meses);
        }
        if (!empty($comunaIds)) {
            $placeholders = implode(',', array_fill(0, count($comunaIds), '?'));
            $sql .= " AND e.comuna_id IN ($placeholders)";
            $params = array_merge($params, $comunaIds);
        }
        if ($establecimientoId) {
            $sql .= " AND o.establecimiento_id = ?";
            $params[] = $establecimientoId;
        }
        $sql .= " GROUP BY o.codigo_serie ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: Errores por Hoja REM (solo tipo_error = 'ERROR')
     */
    public function reporteErroresPorHoja($year, $userId = null, $userRole = null, $meses = [], $comunaIds = [], $establecimientoId = null)
    {
        $sql = "SELECT o.codigo_hoja, COUNT(*) as total 
                FROM observaciones o 
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id 
                WHERE o.anio = ? AND o.tipo_error = 'ERROR' AND o.codigo_hoja IS NOT NULL AND o.codigo_hoja != ''";
        $params = [$year];
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        if (!empty($meses)) {
            $placeholders = implode(',', array_fill(0, count($meses), '?'));
            $sql .= " AND o.mes IN ($placeholders)";
            $params = array_merge($params, $meses);
        }
        if (!empty($comunaIds)) {
            $placeholders = implode(',', array_fill(0, count($comunaIds), '?'));
            $sql .= " AND e.comuna_id IN ($placeholders)";
            $params = array_merge($params, $comunaIds);
        }
        if ($establecimientoId) {
            $sql .= " AND o.establecimiento_id = ?";
            $params[] = $establecimientoId;
        }
        $sql .= " GROUP BY o.codigo_hoja ORDER BY total DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * Filtros comunes de los reportes Plazo/Validador: mismo criterio que los reportes
     * de errores (rol registrador ve solo lo suyo, comuna y establecimiento del filtro).
     * Modifica $sql y $params por referencia; asume alias o = observaciones, e = establecimientos.
     */
    private function aplicarFiltrosPlazoValidador(string &$sql, array &$params, array $meses, $userId, $userRole, array $comunaIds, $establecimientoId): void
    {
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }
        if (!empty($meses)) {
            $placeholders = implode(',', array_fill(0, count($meses), '?'));
            $sql .= " AND o.mes IN ($placeholders)";
            $params = array_merge($params, $meses);
        }
        if (!empty($comunaIds)) {
            $placeholders = implode(',', array_fill(0, count($comunaIds), '?'));
            $sql .= " AND e.comuna_id IN ($placeholders)";
            $params = array_merge($params, $comunaIds);
        }
        if ($establecimientoId) {
            $sql .= " AND o.establecimiento_id = ?";
            $params[] = $establecimientoId;
        }
    }

    /**
     * Subconsulta base de los reportes Plazo/Validador. No usa CTE: se puede
     * ejecutar en MySQL 5.7+ y MariaDB 10.1+. El llamador agrega los filtros
     * con aplicarFiltrosPlazoValidador(), cierra la subconsulta y aplica
     * sqlFiltroSeriePrioritaria().
     *
     * @param string $campoValor 'plazo_entrega' o 'usa_validador'.
     */
    private function sqlBasePlazoValidador(string $campoValor): string
    {
        if (!in_array($campoValor, ['plazo_entrega', 'usa_validador'], true)) {
            throw new InvalidArgumentException('Campo no soportado en reportes Plazo/Validador');
        }

        $serie = $this->seriePrioritaria();

        return "SELECT o.establecimiento_id, o.anio, o.mes, o.usuario_registro_id,
                       e.nombre, e.nombre_corto,
                       o.{$campoValor} AS valor,
                       (TRIM(UPPER(o.codigo_serie)) = '{$serie}') AS es_prioritaria
                FROM observaciones o
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id
                WHERE o.anio = ? AND o.{$campoValor} IS NOT NULL AND o.{$campoValor} != ''";
    }

    /** Serie prioritaria, con fallback si constants.php no se actualizo en el servidor. */
    private function seriePrioritaria(): string
    {
        return defined('SERIE_PRIORITARIA_REPORTES') ? SERIE_PRIORITARIA_REPORTES : 'SERIE A';
    }

    /**
     * Condicion que deja solo la serie prioritaria: si el establecimiento+mes
     * registro SERIE A, la exige; si no, deja todas las series registradas.
     * Para un registrador se compara solo contra sus propias filas; un
     * supervisor agrega todas las filas del establecimiento+mes.
     */
    private function sqlFiltroSeriePrioritaria(string $campoValor, $userRole): string
    {
        $serie = $this->seriePrioritaria();
        $filtroUsuario = ($userRole === ROL_REGISTRADOR)
            ? ' AND oa.usuario_registro_id = b.usuario_registro_id'
            : '';

        return "(b.es_prioritaria = 1 OR NOT EXISTS (
            SELECT 1 FROM observaciones oa
            WHERE oa.establecimiento_id = b.establecimiento_id
              AND oa.anio = b.anio
              AND oa.mes = b.mes
              AND oa.{$campoValor} IS NOT NULL
              AND oa.{$campoValor} != ''
              AND TRIM(UPPER(oa.codigo_serie)) = '{$serie}'{$filtroUsuario}
        ))";
    }

    /**
     * Reporte: Plazo de entrega agregado por establecimiento
     * Agregación binaria por establecimiento+mes sobre la serie prioritaria
     * (SERIE A si existe; si no, todas las series registradas, como antes).
     */
    public function reportePlazoAgregado(int $anio, array $meses = [], $userId = null, $userRole = null, array $comunaIds = [], $establecimientoId = null): array
    {
        $params = [$anio];
        $sql = "SELECT per_mes.establecimiento_id AS id, per_mes.nombre, per_mes.nombre_corto,
                       SUM(per_mes.dentro) as meses_dentro,
                       SUM(per_mes.fuera) as meses_fuera,
                       COUNT(*) as meses_con_datos
                FROM (
                    SELECT b.establecimiento_id, b.nombre, b.nombre_corto, b.mes,
                           MAX(CASE WHEN b.valor = 'dentro_plazo' THEN 1 ELSE 0 END) as dentro,
                           MAX(CASE WHEN b.valor = 'fuera_plazo' THEN 1 ELSE 0 END) as fuera
                    FROM (" . $this->sqlBasePlazoValidador('plazo_entrega');
        $this->aplicarFiltrosPlazoValidador($sql, $params, $meses, $userId, $userRole, $comunaIds, $establecimientoId);
        $sql .= ") b
                    WHERE " . $this->sqlFiltroSeriePrioritaria('plazo_entrega', $userRole) . "
                    GROUP BY b.establecimiento_id, b.nombre, b.nombre_corto, b.mes
                ) per_mes
                GROUP BY per_mes.establecimiento_id, per_mes.nombre, per_mes.nombre_corto
                ORDER BY meses_fuera DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: Plazo de entrega detalle mensual por establecimiento
     */
    public function reportePlazoMensual(int $anio, array $meses = [], $userId = null, $userRole = null, array $comunaIds = [], $establecimientoId = null): array
    {
        $params = [$anio];
        $sql = "SELECT b.establecimiento_id AS id, b.nombre_corto, b.mes,
                       MAX(CASE WHEN b.valor = 'dentro_plazo' THEN 1 ELSE 0 END) as dentro,
                       MAX(CASE WHEN b.valor = 'fuera_plazo' THEN 1 ELSE 0 END) as fuera,
                       COUNT(*) as total_observaciones
                FROM (" . $this->sqlBasePlazoValidador('plazo_entrega');
        $this->aplicarFiltrosPlazoValidador($sql, $params, $meses, $userId, $userRole, $comunaIds, $establecimientoId);
        $sql .= ") b
                WHERE " . $this->sqlFiltroSeriePrioritaria('plazo_entrega', $userRole) . "
                GROUP BY b.establecimiento_id, b.nombre_corto, b.mes
                ORDER BY b.nombre_corto, FIELD(b.mes, 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre')";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: Uso de validador agregado por establecimiento
     * Agregación binaria por establecimiento+mes sobre la serie prioritaria
     * (SERIE A si existe; si no, todas las series registradas, como antes).
     */
    public function reporteValidadorAgregado(int $anio, array $meses = [], $userId = null, $userRole = null, array $comunaIds = [], $establecimientoId = null): array
    {
        $params = [$anio];
        $sql = "SELECT per_mes.establecimiento_id AS id, per_mes.nombre, per_mes.nombre_corto,
                       SUM(per_mes.usa) as meses_usa,
                       SUM(per_mes.no_usa) as meses_no_usa,
                       COUNT(*) as meses_con_datos
                FROM (
                    SELECT b.establecimiento_id, b.nombre, b.nombre_corto, b.mes,
                           MAX(CASE WHEN b.valor = 'si' THEN 1 ELSE 0 END) as usa,
                           MAX(CASE WHEN b.valor = 'no' THEN 1 ELSE 0 END) as no_usa
                    FROM (" . $this->sqlBasePlazoValidador('usa_validador');
        $this->aplicarFiltrosPlazoValidador($sql, $params, $meses, $userId, $userRole, $comunaIds, $establecimientoId);
        $sql .= ") b
                    WHERE " . $this->sqlFiltroSeriePrioritaria('usa_validador', $userRole) . "
                    GROUP BY b.establecimiento_id, b.nombre, b.nombre_corto, b.mes
                ) per_mes
                GROUP BY per_mes.establecimiento_id, per_mes.nombre, per_mes.nombre_corto
                ORDER BY meses_no_usa DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * Reporte: Uso de validador detalle mensual por establecimiento
     */
    public function reporteValidadorMensual(int $anio, array $meses = [], $userId = null, $userRole = null, array $comunaIds = [], $establecimientoId = null): array
    {
        $params = [$anio];
        $sql = "SELECT b.establecimiento_id AS id, b.nombre_corto, b.mes,
                       MAX(CASE WHEN b.valor = 'si' THEN 1 ELSE 0 END) as usa,
                       MAX(CASE WHEN b.valor = 'no' THEN 1 ELSE 0 END) as no_usa,
                       COUNT(*) as total_observaciones
                FROM (" . $this->sqlBasePlazoValidador('usa_validador');
        $this->aplicarFiltrosPlazoValidador($sql, $params, $meses, $userId, $userRole, $comunaIds, $establecimientoId);
        $sql .= ") b
                WHERE " . $this->sqlFiltroSeriePrioritaria('usa_validador', $userRole) . "
                GROUP BY b.establecimiento_id, b.nombre_corto, b.mes
                ORDER BY b.nombre_corto, FIELD(b.mes, 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre')";
        return $this->db->query($sql, $params);
    }

    /**
     * Obtener errores para informe trimestral/anual
     * Filtra tipo_error = 'ERROR', ordena por comuna → categoría establecimiento → establecimiento → mes
     */
    public function getErroresInforme($anio, $trimestre = null, $userId = null, $userRole = null)
    {
        $sql = "SELECT
                    c.nombre as comuna,
                    e.nombre as establecimiento,
                    o.mes,
                    o.codigo_serie,
                    o.codigo_hoja,
                    o.detalle_observacion,
                    o.clasificacion,
                    o.detalle_error,
                    o.estado_actual
                FROM observaciones o
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id
                INNER JOIN comunas c ON e.comuna_id = c.id
                WHERE o.anio = ? AND o.tipo_error = 'ERROR'";

        $params = [$anio];

        // Filtro por trimestre
        if ($trimestre !== null) {
            switch ((int)$trimestre) {
                case 1:
                    $meses = ['Enero', 'Febrero', 'Marzo'];
                    break;
                case 2:
                    $meses = ['Abril', 'Mayo', 'Junio'];
                    break;
                case 3:
                    $meses = ['Julio', 'Agosto', 'Septiembre'];
                    break;
                case 4:
                    $meses = ['Octubre', 'Noviembre', 'Diciembre'];
                    break;
                default:
                    $meses = [];
                    break;
            }
            if (!empty($meses)) {
                $placeholders = implode(',', array_fill(0, count($meses), '?'));
                $sql .= " AND o.mes IN ($placeholders)";
                $params = array_merge($params, $meses);
            }
        }

        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }

        $sql .= " ORDER BY c.nombre,
                    CASE
                        WHEN e.nombre LIKE '%HOSPITAL%' THEN 1
                        WHEN e.nombre LIKE '%CESFAM%' THEN 2
                        WHEN e.nombre LIKE '%CECOSF%' THEN 3
                        WHEN e.nombre LIKE '%POSTA%' THEN 4
                        ELSE 5
                    END,
                    e.nombre,
                    FIELD(o.mes, 'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre')";

        return $this->db->query($sql, $params);
    }

    /**
     * Datos del Boletin Informativo de Errores REM.
     *
     * Solo tipo_error = 'ERROR'. Jerarquia de salida:
     *   comuna -> categoria de establecimiento -> establecimiento -> mes
     *
     * Metodo propio (no se reusa reporteDetalladoPDF) porque ese ya lo
     * consumen api/export.php y worker_reportes.php: cambiar su SELECT
     * alteraria un contrato en produccion. Aqui ademas se necesita
     * respuesta_establecimiento y el comentario del supervisor.
     */
    public function getBoletinErrores($filters = [], $userId = null, $userRole = null)
    {
        $sql = "SELECT
                    c.id AS comuna_id,
                    c.nombre AS comuna,
                    e.id AS establecimiento_id,
                    e.nombre AS establecimiento,
                    e.nombre_corto,
                    e.codigo_establecimiento,
                    o.id AS observacion_id,
                    o.mes,
                    o.codigo_serie,
                    o.codigo_hoja,
                    o.detalle_observacion,
                    o.clasificacion,
                    o.estado_actual,
                    o.plazo_entrega,
                    o.usa_validador,
                    o.fecha_registro,
                    o.fecha_revision,
                    ur.nombre_completo AS registrador,
                    us.nombre_completo AS supervisor
                FROM observaciones o
                INNER JOIN establecimientos e ON o.establecimiento_id = e.id
                INNER JOIN comunas c ON e.comuna_id = c.id
                INNER JOIN usuarios ur ON o.usuario_registro_id = ur.id
                LEFT JOIN usuarios us ON o.usuario_supervisor_id = us.id
                WHERE o.tipo_error = 'ERROR'";
        $params = [];

        if (!empty($filters['anio'])) {
            $sql .= " AND o.anio = ?";
            $params[] = $filters['anio'];
        }
        if (!empty($filters['comuna_id'])) {
            $sql .= " AND c.id = ?";
            $params[] = $filters['comuna_id'];
        }
        if (!empty($filters['establecimiento_id'])) {
            $sql .= " AND e.id = ?";
            $params[] = $filters['establecimiento_id'];
        }
        if (!empty($filters['mes'])) {
            $sql .= " AND o.mes = ?";
            $params[] = $filters['mes'];
        }
        if (!empty($filters['meses']) && is_array($filters['meses'])) {
            $placeholders = implode(',', array_fill(0, count($filters['meses']), '?'));
            $sql .= " AND o.mes IN ($placeholders)";
            $params = array_merge($params, array_values($filters['meses']));
        }
        if (!empty($filters['clasificacion'])) {
            $sql .= " AND o.clasificacion = ?";
            $params[] = $filters['clasificacion'];
        }
        if (!empty($filters['estado'])) {
            $sql .= " AND o.estado_actual = ?";
            $params[] = $filters['estado'];
        }

        // Guarda defensiva: el boletin es de supervisor, pero si alguna vez
        // se invoca con rol registrador, se acota a sus propios registros.
        if ($userRole === ROL_REGISTRADOR && $userId) {
            $sql .= " AND o.usuario_registro_id = ?";
            $params[] = $userId;
        }

        $sql .= " ORDER BY c.nombre,
                    CASE
                        WHEN e.nombre LIKE '%HOSPITAL%' THEN 1
                        WHEN e.nombre LIKE '%CESFAM%'
                          OR e.nombre LIKE '%CENTRO DE SALUD FAMILIAR%' THEN 2
                        WHEN e.nombre LIKE '%CECOSF%'
                          OR e.nombre LIKE '%CENTRO COMUNITARIO%' THEN 3
                        WHEN e.nombre LIKE '%COSAM%'
                          OR e.nombre LIKE '%CESAM%'
                          OR e.nombre LIKE '%CDR%' THEN 4
                        WHEN e.nombre LIKE '%POSTA%'
                          OR e.nombre LIKE '%PSR%' THEN 5
                        ELSE 6
                    END,
                    e.nombre,
                    FIELD(o.mes,'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'),
                    o.codigo_serie, o.codigo_hoja, o.fecha_registro";

        return $this->db->query($sql, $params);
    }

    /**
     * Resumen ejecutivo del boletin, calculado sobre las filas ya obtenidas
     * para no duplicar el WHERE en una segunda consulta.
     */
    public static function resumenBoletin(array $datos)
    {
        $establecimientos = [];
        $comunas = [];
        $corregidos = 0;
        $sinRespuesta = 0;

        foreach ($datos as $row) {
            $establecimientos[$row['establecimiento_id']] = true;
            $comunas[$row['comuna_id']] = true;
            if (esCorregido($row['clasificacion'] ?? null, $row['estado_actual'] ?? null)) {
                $corregidos++;
            }
            if (strtolower(trim((string) ($row['clasificacion'] ?? ''))) === CLASIF_SIN_RESPUESTA) {
                $sinRespuesta++;
            }
        }

        $total = count($datos);

        return [
            'total_errores' => $total,
            'corregidos' => $corregidos,
            'sin_respuesta' => $sinRespuesta,
            'pct_corregidos' => $total > 0 ? round(($corregidos / $total) * 100, 1) : 0.0,
            'establecimientos' => count($establecimientos),
            'comunas' => count($comunas)
        ];
    }
}
