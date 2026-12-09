"""PREVERIX · Servidor MCP de solo lectura (Día 4).

Expone la base de evidencias a los agentes con dos herramientas:
  - buscar_cargos(familia, nivel, solo_sin_titular)
  - ver_afirmaciones(codigo)

Seguridad:
  - Se conecta con un usuario propio de MySQL (MCP_DB_USER) que solo tiene
    permiso SELECT (database/usuario-mcp.sql). Nunca root.
  - Además, solo ejecuta SELECT con parámetros; no hay ninguna herramienta
    que escriba.
  - Las credenciales se leen del archivo .env de la raíz (no se sube).

Ejecución: lo lanza Visual Studio Code (.vscode/mcp.json) por stdio.
"""

from __future__ import annotations

import os
import sys
from pathlib import Path

import pymysql

try:  # SDK de MCP 2.x
    from mcp.server import MCPServer as Servidor
except ImportError:  # SDK de MCP 1.x
    from mcp.server.fastmcp import FastMCP as Servidor

RAIZ = Path(__file__).resolve().parent.parent

FAMILIAS = ["Compras de bienes", "Contratos", "Materiales y almacenes"]
NIVELES = ["Gerencia", "Jefatura/Superintendencia", "Profesional"]
JERARQUIA = [
    "Confirmado por el cliente",
    "Corroborado por fuentes independientes",
    "Declarado por el profesional",
    "Reportado por tercero",
    "Validado por el usuario",
    "Sugerido por PREVERIX",
    "Pendiente o en conflicto",
]


def cargar_env() -> None:
    """Lee .env de la raíz sin dependencias extra (no pisa variables ya definidas)."""
    ruta = RAIZ / ".env"
    if not ruta.is_file():
        return
    for linea in ruta.read_text(encoding="utf-8").splitlines():
        linea = linea.strip()
        if not linea or linea.startswith("#") or "=" not in linea:
            continue
        clave, valor = linea.split("=", 1)
        os.environ.setdefault(clave.strip(), valor.strip().strip("\"'"))


cargar_env()


def conectar() -> pymysql.connections.Connection:
    usuario = os.environ.get("MCP_DB_USER", "preverix_mcp")
    if usuario.lower() == "root":
        raise RuntimeError("El servidor MCP no se conecta con root: use el usuario de solo lectura.")
    return pymysql.connect(
        host=os.environ.get("MCP_DB_HOST", "127.0.0.1"),
        port=int(os.environ.get("MCP_DB_PORT", "3306")),
        user=usuario,
        password=os.environ.get("MCP_DB_PASS", ""),
        database=os.environ.get("MCP_DB_NAME", "preverix"),
        charset="utf8mb4",
        cursorclass=pymysql.cursors.DictCursor,
    )


def consultar(sql: str, parametros: tuple = ()) -> list[dict]:
    if not sql.lstrip().upper().startswith("SELECT"):
        raise RuntimeError("Este servidor solo ejecuta SELECT.")
    con = conectar()
    try:
        with con.cursor() as cur:
            cur.execute(sql, parametros)
            filas = cur.fetchall()
    finally:
        con.close()
    # Fechas a texto para que la respuesta sea JSON.
    return [{k: (v.isoformat() if hasattr(v, "isoformat") else v) for k, v in f.items()} for f in filas]


def elegir(valor: str | None, opciones: list[str], nombre: str) -> str | None:
    """Acepta mayúsculas/minúsculas y nombres parciales: «contratos» → «Contratos»."""
    if not valor:
        return None
    v = valor.strip().lower()
    for o in opciones:
        if o.lower() == v or o.lower().startswith(v) or v in o.lower():
            return o
    raise ValueError(f"{nombre} no válido: {valor}. Opciones: {', '.join(opciones)}")


servidor = Servidor(
    "preverix",
    instructions=(
        "Base de evidencias de PREVERIX (solo lectura). Cada dato es una afirmación con fuente, "
        "estado de evidencia y vigencia. «Sugerido por PREVERIX» es una inferencia, no un hecho. "
        "Los códigos DEMO- son registros simulados."
    ),
)


@servidor.tool()
def buscar_cargos(familia: str | None = None, nivel: str | None = None, solo_sin_titular: bool = False) -> list[dict]:
    """Busca cargos de la organización cliente.

    Args:
        familia: «Compras de bienes», «Contratos» o «Materiales y almacenes» (opcional).
        nivel: «Gerencia», «Jefatura/Superintendencia» o «Profesional» (opcional).
        solo_sin_titular: si es true, devuelve solo cargos sin una persona vigente.

    Devuelve por cada cargo: código, título original, idioma, traducción, familia, nivel,
    titulares vigentes y su estado de evidencia (el de mayor certeza entre sus afirmaciones vigentes).
    """
    f = elegir(familia, FAMILIAS, "familia")
    n = elegir(nivel, NIVELES, "nivel")
    sql = """
        SELECT k.codigo, k.titulo_original, k.idioma, k.titulo_es AS traduccion_es, k.familia, k.nivel,
               IF(k.es_simulado = 1, 'Simulado', 'Real') AS origen,
               (SELECT GROUP_CONCAT(CONCAT(p.codigo_demo, ' ', p.nombre_display) SEPARATOR '; ')
                  FROM vinculo v JOIN persona p ON p.id = v.id_persona
                 WHERE v.id_cargo = k.id AND v.es_vigente = 1) AS titulares,
               (SELECT GROUP_CONCAT(DISTINCT c.estado_evidencia SEPARATOR '|')
                  FROM claim c WHERE c.id_cargo = k.id AND c.es_historico = 0) AS estados
          FROM cargo k
         WHERE (%s IS NULL OR k.familia = %s) AND (%s IS NULL OR k.nivel = %s)
         ORDER BY k.familia, k.nivel, k.codigo
    """
    filas = consultar(sql, (f, f, n, n))
    resultado = []
    for fila in filas:
        if solo_sin_titular and fila["titulares"]:
            continue
        estados = (fila.pop("estados") or "").split("|")
        fila["estado"] = next((e for e in JERARQUIA if e in estados), "Sin evidencia")
        fila["titulares"] = fila["titulares"] or "Sin titular"
        resultado.append(fila)
    return resultado


@servidor.tool()
def ver_afirmaciones(codigo: str) -> dict:
    """Devuelve las afirmaciones vigentes de un cargo (ej. DEMO-C06) o de una persona (ej. DEMO-001).

    Cada afirmación trae: código, atributo, valor, estado de evidencia, vigencia, fuente
    (código, título, tipo, enlace), fecha del dato y fecha de consulta.
    """
    codigo = codigo.strip()
    cargo = consultar("SELECT id, codigo, titulo_original, titulo_es, familia, nivel FROM cargo WHERE codigo = %s", (codigo,))
    persona = [] if cargo else consultar(
        "SELECT id, codigo_demo AS codigo, nombre_display FROM persona WHERE codigo_demo = %s", (codigo,))
    if not cargo and not persona:
        return {"codigo": codigo, "error": "No existe un cargo ni una persona con ese código."}
    sujeto = (cargo or persona)[0]
    columna = "id_cargo" if cargo else "id_persona"
    afirmaciones = consultar(
        f"""SELECT c.codigo_claim, c.numero_version, c.atributo, c.texto AS valor, c.idioma, c.traduccion_es,
                   c.estado_evidencia, c.estado_vigencia,
                   f.codigo AS fuente_codigo, f.titulo AS fuente_titulo, f.tipo AS fuente_tipo, f.url AS fuente_url,
                   f.fecha_dato, f.fecha_consulta
              FROM claim c JOIN fuente f ON f.id = c.id_fuente
             WHERE c.{columna} = %s AND c.es_historico = 0
             ORDER BY c.atributo, c.codigo_claim""",
        (sujeto.pop("id"),),
    )
    return {"tipo": "cargo" if cargo else "persona", "sujeto": sujeto, "afirmaciones": afirmaciones}


# ---------------------------------------------------------------------------
# Día 5 · herramientas nuevas (también de solo lectura)
# ---------------------------------------------------------------------------
FRASE_CIERRE = "Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos"


def estado_de_celda(aplica: bool, afirmaciones: list[dict]) -> str:
    """Mismas reglas que lib/auditor.php (estado_de_celda). Código, sin IA."""
    if not aplica:
        return "No aplica"
    if not afirmaciones:
        return "Sin evidencia"
    for a in afirmaciones:
        if a["estado_evidencia"] in ("Confirmado por el cliente", "Corroborado por fuentes independientes") \
                and a["estado_vigencia"] == "Vigente con evidencia":
            return "Con evidencia del cliente"
    for a in afirmaciones:
        if a["estado_evidencia"] not in ("Sugerido por PREVERIX", "Pendiente o en conflicto"):
            return "Evidencia parcial"
    return "Solo sugerida"


@servidor.tool()
def ver_vacios() -> dict:
    """Resultado del auditor de vacíos: las 9 celdas de la matriz familia × nivel con su estado,
    y por cada celda con vacío (Sin evidencia, Solo sugerida, Evidencia parcial) el motivo y la
    tarea correctiva. Si no hay vacíos devuelve la frase de cierre (nunca «cobertura total»).
    Las reglas son las mismas de lib/auditor.php; el resultado oficial está en app/api/auditoria.php.
    """
    exp = consultar("SELECT id FROM expediente WHERE estado = 'activo' LIMIT 1")
    if not exp:
        return {"error": "No hay expediente activo."}
    celdas = consultar(
        """SELECT familia, nivel, codigo, prioridad, aplica FROM celda_matriz WHERE id_expediente = %s
           ORDER BY FIELD(familia, 'Compras de bienes', 'Contratos', 'Materiales y almacenes'),
                    FIELD(nivel, 'Gerencia', 'Jefatura/Superintendencia', 'Profesional')""",
        (exp[0]["id"],),
    )
    resultado, vacios = [], []
    for c in celdas:
        afirmaciones = consultar(
            """SELECT c.codigo_claim, c.estado_evidencia, c.estado_vigencia FROM claim c JOIN cargo k ON k.id = c.id_cargo
                WHERE c.es_historico = 0 AND k.familia = %s AND k.nivel = %s
               UNION
               SELECT c.codigo_claim, c.estado_evidencia, c.estado_vigencia FROM claim c
                 JOIN vinculo v ON v.id_persona = c.id_persona AND v.es_vigente = 1
                 JOIN cargo k ON k.id = v.id_cargo
                WHERE c.es_historico = 0 AND k.familia = %s AND k.nivel = %s""",
            (c["familia"], c["nivel"], c["familia"], c["nivel"]),
        )
        estado = estado_de_celda(bool(c["aplica"]), afirmaciones)
        celda = f"{c['familia']} · {c['nivel']}" + (f" ({c['codigo']})" if c["codigo"] else "")
        fila = {"celda": celda, "estado": estado, "prioridad": c["prioridad"],
                "afirmaciones": [a["codigo_claim"] for a in afirmaciones]}
        if estado in ("Sin evidencia", "Solo sugerida", "Evidencia parcial"):
            fila["motivo"] = {
                "Sin evidencia": "Ninguna afirmación vigente apunta a un cargo de esta celda.",
                "Solo sugerida": "Solo hay inferencias o datos en conflicto; nada verificado.",
                "Evidencia parcial": "Hay datos de terceros o declarados, pero ninguno confirmado por el cliente y vigente.",
            }[estado]
            fila["tarea_correctiva"] = (
                f"Buscar en las fuentes oficiales del cliente el cargo de {c['nivel']} de {c['familia']} "
                "y registrar la afirmación con su fuente."
            )
            vacios.append(fila)
        resultado.append(fila)
    return {"celdas": resultado, "vacios": vacios, "total_vacios": len(vacios),
            "cierre": None if vacios else FRASE_CIERRE}


@servidor.tool()
def ver_expediente() -> dict:
    """Ficha del caso: cliente, país, oferta, ruta y objetivo del expediente activo, las seis
    acciones R01 con su estado y canal, y el último plan aceptado (si existe)."""
    exp = consultar("SELECT id, cliente, pais, oferta, ruta, objetivo, creado_en FROM expediente WHERE estado = 'activo' LIMIT 1")
    if not exp:
        return {"error": "No hay expediente activo."}
    ficha = exp[0]
    acciones = consultar(
        """SELECT a.orden, a.hito, a.descripcion, a.canal, a.estado, c.codigo_claim AS afirmacion_respaldo
             FROM accion a LEFT JOIN claim c ON c.id = a.id_claim_respaldo
            WHERE a.id_expediente = %s ORDER BY a.orden""",
        (ficha.pop("id"),),
    )
    plan = consultar("SELECT id, aceptado_en FROM plan_r01 ORDER BY id DESC LIMIT 1")
    pasos = []
    if plan:
        pasos = consultar(
            "SELECT paso, accion, cargo_o_canal, pertinencia, confianza, afirmaciones_citadas, estado "
            "FROM plan_paso WHERE id_plan = %s ORDER BY paso", (plan[0]["id"],))
    return {"expediente": ficha, "acciones_r01": acciones,
            "plan_aceptado": {"aceptado_en": plan[0]["aceptado_en"], "pasos": pasos} if plan else None}


if __name__ == "__main__":
    print("Servidor MCP PREVERIX (solo lectura) iniciado por stdio", file=sys.stderr)
    servidor.run()
