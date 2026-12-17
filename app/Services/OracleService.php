<?php

namespace App\Services;

class OracleService
{
    private $connection;
    private array $config;
    private ?string $lastError = null;

    public function __construct()
    {
        $this->config = [
            'host' => '192.168.1.108',
            'port' => '1521',
            'service_name' => 'rp',
            'user' => 'consulta',
            'password' => 'francisco',
        ];
    }

    public function connect(): bool
    {
        if (!function_exists('oci_connect')) {
            $this->lastError = 'La extensión PHP oci8 no está instalada/habilitada en el servidor.';
            error_log("Oracle: Extension oci8 no esta instalada");
            return false;
        }

        $connectionString = "(DESCRIPTION=(ADDRESS=(PROTOCOL=TCP)(HOST={$this->config['host']})(PORT={$this->config['port']}))(CONNECT_DATA=(SERVICE_NAME={$this->config['service_name']})))";

        $this->connection = @oci_connect(
            $this->config['user'],
            $this->config['password'],
            $connectionString,
            'AL32UTF8'
        );

        if (!$this->connection) {
            $error = oci_error();
            $this->lastError = $error['message'] ?? 'Unknown error';
            error_log("Oracle Connection Error: " . $this->lastError);
            return false;
        }

        $this->lastError = null;

        return true;
    }

    public function disconnect(): void
    {
        if ($this->connection) {
            oci_close($this->connection);
            $this->connection = null;
        }
    }

    public function isConnected(): bool
    {
        return $this->connection !== null;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function query(string $sql): array
    {
        if (!$this->isConnected()) {
            $this->connect();
        }

        if (!$this->isConnected()) {
            return [];
        }

        $statement = oci_parse($this->connection, $sql);

        if (!$statement) {
            $error = oci_error($this->connection);
            $this->lastError = $error['message'] ?? 'Unknown error';
            error_log("Oracle Query Error: " . $this->lastError);
            return [];
        }

        $executeResult = @oci_execute($statement);

        if (!$executeResult) {
            $error = oci_error($statement);
            $this->lastError = $error['message'] ?? 'Unknown error';
            error_log("Oracle Execute Error: " . $this->lastError);
            oci_free_statement($statement);
            return [];
        }

        $results = [];
        if (strtoupper(oci_statement_type($statement)) === 'SELECT') {
            while ($row = oci_fetch_assoc($statement)) {
                $results[] = $row;
            }
        }

        oci_free_statement($statement);

        return $results;
    }

    public function getTramites(): array
    {
        $sql = "SELECT * FROM (
            SELECT t.cod_tramsec tramite,
                t.fecha_reg,
                (SUM(ta.valor)-SUM(ta.valor_dscto) + NVL((SELECT SUM(tr.valor*tr.cant) FROM tramite_rubro tr WHERE tr.cod_tram=t.cod_tram), 0)) valor,
                p.tip_identificacion,
                p.identificacion,
                SUBSTR(
                    TRIM(
                        NVL(p.pri_apellido, '') || ' ' || NVL(p.seg_apellido, '') || ' ' ||
                        NVL(p.pri_nombre, '') || ' ' || NVL(p.seg_nombre, '')
                    ),
                    1, 30
                ) AS nombre
            FROM tramite t
            INNER JOIN tramite_acto ta ON t.cod_tram=ta.cod_tram
            INNER JOIN persona p ON t.cod_persol=p.cod_per
            WHERE t.fecha_reg >= TRUNC(SYSDATE, 'YYYY')
            AND t.fecha_reg < ADD_MONTHS(TRUNC(SYSDATE, 'YYYY'), 12)
            AND t.cod_pro = 'INSCRIPCION'
            AND ta.f_inscripcion IS NULL AND ta.no_inscripcion IS NULL
            AND t.estado NOT IN ('INACTIVO', 'ANULADO')
            AND NOT EXISTS (
                SELECT 1
                FROM traact_obs_legal tol
                WHERE tol.cod_tram=t.cod_tram
                AND tol.estado='OBSERVADO'
            )
            AND NOT EXISTS (
                SELECT 1
                FROM tramite_caja tc
                WHERE tc.cod_tram=t.cod_tram
                AND tc.estado IS NOT NULL
            )
            GROUP BY t.cod_tramsec, t.cod_tram, t.fecha_reg, tip_identificacion, p.identificacion, SUBSTR(
                    TRIM(
                        NVL(p.pri_apellido, '') || ' ' || NVL(p.seg_apellido, '') || ' ' ||
                        NVL(p.pri_nombre, '') || ' ' || NVL(p.seg_nombre, '')
                    ),
                    1, 30
                )
            ORDER BY valor DESC
        ) WHERE valor > 0";

        return $this->query($sql);
    }
}
