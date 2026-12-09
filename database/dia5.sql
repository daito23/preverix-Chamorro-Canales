-- =====================================================================
-- PREVERIX PMV · Día 5 · database/dia5.sql
-- Migración sobre la base del Día 4: NO borra datos. Se puede importar dos veces.
-- Enmiendas (design.md, «Enmiendas del Día 5»):
--   D5-01  plan_r01 y plan_paso: plan propuesto por el agente y ACEPTADO por la persona.
--   D5-02  informe: resúmenes de auditoría que guarda el flujo de n8n (texto ≤ 1000).
-- =====================================================================

SET NAMES utf8mb4;
USE preverix;

CREATE TABLE IF NOT EXISTS plan_r01 (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    id_expediente  INT          NOT NULL,
    json_propuesto MEDIUMTEXT   NOT NULL,
    vacios_que_limitan TEXT     NULL,
    advertencia    VARCHAR(255) NOT NULL,
    aceptado_en    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_plan_expediente FOREIGN KEY (id_expediente) REFERENCES expediente(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plan_paso (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    id_plan              INT          NOT NULL,
    paso                 TINYINT      NOT NULL,
    accion               TEXT         NOT NULL,
    cargo_o_canal        VARCHAR(255) NOT NULL,
    pertinencia          ENUM('alta','media','baja') NOT NULL,
    confianza            ENUM('Confirmado por el cliente','Declarado por el profesional',
                              'Corroborado por fuentes independientes','Reportado por tercero',
                              'Sugerido por PREVERIX','Pendiente o en conflicto','Validado por el usuario') NOT NULL,
    afirmaciones_citadas VARCHAR(500) NOT NULL,
    es_verificacion      TINYINT(1)   NOT NULL,
    simulado             TINYINT(1)   NOT NULL,
    estado               ENUM('pendiente','en gestión','completado') NOT NULL DEFAULT 'pendiente',
    CONSTRAINT fk_paso_plan FOREIGN KEY (id_plan) REFERENCES plan_r01(id) ON DELETE RESTRICT,
    CONSTRAINT uq_paso UNIQUE (id_plan, paso),
    CONSTRAINT ck_paso_citas CHECK (CHAR_LENGTH(TRIM(afirmaciones_citadas)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS informe (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    texto      VARCHAR(1000) NOT NULL,
    origen     VARCHAR(40)   NOT NULL DEFAULT 'n8n',
    creado_en  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ck_informe_texto CHECK (CHAR_LENGTH(TRIM(texto)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
