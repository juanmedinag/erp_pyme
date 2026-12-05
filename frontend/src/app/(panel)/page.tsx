"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { api, ErrorApi, type Tablero, type TipoMovimiento } from "@/lib/api";
import { fechaHora, numero, pesos } from "@/lib/formato";
import { Aviso, Cargando, Encabezado, Etiqueta, Indicador } from "@/components/ui";

const TIPO: Record<TipoMovimiento, string> = {
  ENTRADA: "Entrada",
  SALIDA: "Salida",
  DEVOLUCION: "Devolución",
  AJUSTE: "Ajuste",
};

export default function PaginaInicio() {
  const [datos, setDatos] = useState<Tablero | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api<Tablero>("/inventario/tablero")
      .then(setDatos)
      .catch((e) => setError(e instanceof ErrorApi ? e.message : "No se pudo cargar el tablero."));
  }, []);

  if (error) return <Aviso>{error}</Aviso>;
  if (!datos) return <Cargando />;

  return (
    <>
      <Encabezado titulo="Inicio">
        <Link href="/movimientos?nuevo=1" className="boton boton-primario">Nuevo movimiento</Link>
      </Encabezado>

      {datos.totalProductos === 0 && (
        <div className="mb-4">
          <Aviso tono="info">No hay productos registrados.</Aviso>
        </div>
      )}

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Indicador rotulo="Productos activos" valor={numero(datos.productosActivos)} />
        <Indicador
          rotulo="Bajo punto de reorden"
          valor={numero(datos.productosPorReponer)}
          alerta={datos.productosPorReponer > 0}
        />
        <Indicador rotulo="Sin stock" valor={numero(datos.productosSinStock)} alerta={datos.productosSinStock > 0} />
        <Indicador rotulo="Valor inventario" valor={pesos(datos.valorInventario)} />
      </div>

      <p className="mt-2 text-gray-600">
        Entradas: {numero(datos.movimientos.ENTRADA ?? 0)} | Salidas: {numero(datos.movimientos.SALIDA ?? 0)} |
        Devoluciones: {numero(datos.movimientos.DEVOLUCION ?? 0)}{" | "}
        Ajustes: {numero(datos.movimientos.AJUSTE ?? 0)}
      </p>

      <h2 className="mb-2 mt-6 font-semibold">Por reponer</h2>
      <div className="tarjeta overflow-x-auto">
        <table className="tabla">
          <thead>
            <tr>
              <th>SKU</th>
              <th>Producto</th>
              <th>Categoría</th>
              <th className="num">Stock</th>
              <th className="num">Punto de reorden</th>
              <th className="num">Faltante</th>
            </tr>
          </thead>
          <tbody>
            {datos.reposicion.map((p) => (
              <tr key={p.id}>
                <td>{p.sku}</td>
                <td>{p.nombre}</td>
                <td>{p.categoria}</td>
                <td className={`num ${p.stockActual === 0 ? "text-red-700" : ""}`}>
                  {numero(p.stockActual)} {p.unidadMedida}
                </td>
                <td className="num">{numero(p.puntoReorden)}</td>
                <td className="num">{numero(p.faltante)}</td>
              </tr>
            ))}
          </tbody>
        </table>
        {datos.reposicion.length === 0 && <p className="px-3 py-4 text-gray-500">Sin productos por reponer.</p>}
      </div>

      <div className="mb-2 mt-6 flex items-baseline justify-between">
        <h2 className="font-semibold">Últimos movimientos</h2>
        <Link href="/movimientos" className="text-acento hover:underline">Ver todos</Link>
      </div>
      <div className="tarjeta overflow-x-auto">
        <table className="tabla">
          <thead>
            <tr>
              <th>Fecha</th>
              <th>SKU</th>
              <th>Producto</th>
              <th>Tipo</th>
              <th className="num">Cantidad</th>
              <th className="num">Stock ant.</th>
              <th className="num">Stock post.</th>
            </tr>
          </thead>
          <tbody>
            {datos.ultimosMovimientos.map((m) => (
              <tr key={m.id}>
                <td className="whitespace-nowrap">{fechaHora(m.creadoEn)}</td>
                <td>{m.sku}</td>
                <td>{m.producto}</td>
                <td>
                  <Etiqueta tono={m.tipo === "SALIDA" ? "peligro" : m.tipo === "ENTRADA" ? "exito" : "info"}>
                    {TIPO[m.tipo]}
                  </Etiqueta>
                </td>
                <td className="num">{m.efecto > 0 ? "+" : ""}{numero(m.efecto)}</td>
                <td className="num">{numero(m.stockAnterior)}</td>
                <td className="num">{numero(m.stockPosterior)}</td>
              </tr>
            ))}
          </tbody>
        </table>
        {datos.ultimosMovimientos.length === 0 && <p className="px-3 py-4 text-gray-500">Sin movimientos.</p>}
      </div>
    </>
  );
}
