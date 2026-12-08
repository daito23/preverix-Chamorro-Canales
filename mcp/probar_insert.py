"""PREVERIX · Prueba E5: el usuario del servidor MCP NO puede escribir.

Se conecta con las mismas credenciales que el servidor MCP (MCP_DB_* del .env)
e intenta un INSERT. El resultado esperado es el error 1142 de MySQL:
«INSERT command denied to user 'preverix_mcp'».

Uso:  python mcp/probar_insert.py
"""

import pymysql

from servidor import conectar

SQL = ("INSERT INTO fuente (codigo, titulo, tipo, es_simulada, fecha_consulta) "
       "VALUES ('DEMO-F-MCP', 'Intento de escritura desde MCP', 'otro', 1, CURDATE())")

if __name__ == "__main__":
    con = conectar()
    print(f"Conectado como: {con.user.decode() if isinstance(con.user, bytes) else con.user}")
    print(f"Ejecutando: {SQL}")
    try:
        with con.cursor() as cur:
            cur.execute(SQL)
        con.commit()
        print("RESULTADO: el INSERT se ejecutó. ¡El usuario tiene permisos de escritura! Revise database/usuario-mcp.sql")
    except pymysql.err.OperationalError as ex:
        print(f"RESULTADO ESPERADO: el INSERT fue rechazado por permisos -> {ex}")
    finally:
        con.close()
