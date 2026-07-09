-- Recalcula stock_actual usando solo movimientos contables:
-- COMPRA, PEDIDO, MANUAL u otro origen_tipo NO NULO.
-- Ignora movimientos antiguos con origen_tipo NULL que causaban sumas incorrectas.
UPDATE productos p
LEFT JOIN (
    SELECT
        id_producto,
        SUM(
            CASE
                WHEN UPPER(tipo_movimiento) IN ('ENTRADA', 'DEVOLUCION') THEN cantidad
                WHEN UPPER(tipo_movimiento) = 'SALIDA' THEN -cantidad
                ELSE 0
            END
        ) AS stock_calculado
    FROM inventario
    WHERE state = 'a'
      AND origen_tipo IS NOT NULL
      AND UPPER(tipo_movimiento) <> 'AJUSTE'
    GROUP BY id_producto
) m ON m.id_producto = p.id
SET p.stock_actual = COALESCE(m.stock_calculado, 0)
WHERE p.state = 'a';
