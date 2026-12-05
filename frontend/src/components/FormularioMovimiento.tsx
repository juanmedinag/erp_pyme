"use client";

import { useEffect, useState } from "react";
import {
  almacen,
  api,
  ErrorApi,
  type MovimientoRegistrado,
  type Pagina,
  type Producto,
  type TipoMovimiento,
} from "@/lib/api";
import { numero } from "@/lib/formato";
import { Aviso, Modal } from "./ui";

/**
 * Formulario de movimiento. Sin `producto` muestra un selector.
 * Si la API devuelve alerta de reposición se muestra antes de cerrar.
 */
export function FormularioMovimiento({
  producto: productoFijo,
  alCerrar,
  alRegistrar,
}: {
  producto?: Producto | null;
  alCerrar: () => void;
  alRegistrar: (mensaje: string) => void | Promise<void>;
}) {
  const [productos, setProductos] = useState<Producto[]>([]);
  const [idProducto, setIdProducto] = useState(productoFijo ? String(productoFijo.id) : "");
  const [tipo, setTipo] = useState<TipoMovimiento>("ENTRADA");
  const [cantidad, setCantidad] = useState("");
  const [precioUnitario, setPrecioUnitario] = useState("");
  const [motivo, setMotivo] = useState("");
  const [referencia, setReferencia] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [campos, setCampos] = useState<Record<string, string>>({});
  const [enviando, setEnviando] = useState(false);
  const [alerta, setAlerta] = useState<MovimientoRegistrado | null>(null);

  useEffect(() => {
    if (productoFijo) return;
    api<Pagina<Producto>>("/productos?soloActivos=true&porPagina=200")
      .then((r) => setProductos(r.contenido))
      .catch(() => setProductos([]));
  }, [productoFijo]);

  const producto = productoFijo ?? productos.find((p) => String(p.id) === idProducto) ?? null;
  const esAjuste = tipo === "AJUSTE";
  const puedeAjustar = almacen.sesion()?.rol === "ADMINISTRADOR";

  async function enviar(evento: React.FormEvent) {
    evento.preventDefault();
    setError(null);
    setCampos({});
    setEnviando(true);
    try {
      const resultado = await api<MovimientoRegistrado>("/movimientos", {
        metodo: "POST",
        cuerpo: {
          idProducto: Number(idProducto),
          tipo,
          ...(esAjuste
            ? { stockContado: cantidad === "" ? null : Number(cantidad), stockEsperado: producto?.stockActual ?? null }
            : { cantidad: Number(cantidad || 0) }),
          motivo: motivo.trim() || null,
          referencia: referencia.trim() || null,
          precioUnitario: tipo === "ENTRADA" && precioUnitario !== "" ? Number(precioUnitario) : null,
        },
      });

      if (resultado.reposicion.estado === "warning") {
        setAlerta(resultado);
        setEnviando(false);
        return;
      }
      await alRegistrar(mensajeExito(resultado));
    } catch (e) {
      if (e instanceof ErrorApi) {
        setError(e.message);
        setCampos(e.campos ?? {});
      } else {
        setError("No se pudo registrar el movimiento.");
      }
      setEnviando(false);
    }
  }

  if (alerta) {
    return (
      <Modal titulo="Reposición" alCerrar={() => void alRegistrar(mensajeExito(alerta))} ancho="max-w-md">
        <Aviso tono="aviso">{alerta.reposicion.mensaje}</Aviso>
        <p className="mt-3 text-gray-700">
          Stock: {numero(alerta.movimiento.stockPosterior)} {alerta.movimiento.unidadMedida}, punto de
          reorden: {numero(alerta.reposicion.puntoReorden)}
        </p>
        <div className="mt-4 flex justify-end">
          <button type="button" className="boton boton-primario" onClick={() => void alRegistrar(mensajeExito(alerta))}>
            Aceptar
          </button>
        </div>
      </Modal>
    );
  }

  return (
    <Modal
      titulo={productoFijo ? `Movimiento: ${productoFijo.nombre}` : "Nuevo movimiento"}
      alCerrar={() => !enviando && alCerrar()}
    >
      <form onSubmit={enviar} className="space-y-3" noValidate>
        {error && <Aviso>{error}</Aviso>}

        {!productoFijo && (
          <div>
            <label htmlFor="mov-producto" className="etiqueta-campo">Producto</label>
            <select
              id="mov-producto"
              className="campo"
              value={idProducto}
              onChange={(e) => setIdProducto(e.target.value)}
            >
              <option value="">Seleccionar</option>
              {productos.map((p) => (
                <option key={p.id} value={p.id}>{p.sku} - {p.nombre}</option>
              ))}
            </select>
            {campos.idProducto && <p className="error-campo">{campos.idProducto}</p>}
          </div>
        )}

        {producto && (
          <p className="text-gray-600">
            Stock actual: {numero(producto.stockActual)} {producto.unidadMedida}
          </p>
        )}

        <div className="grid gap-3 sm:grid-cols-2">
          <div>
            <label htmlFor="mov-tipo" className="etiqueta-campo">Tipo</label>
            <select
              id="mov-tipo"
              className="campo"
              value={tipo}
              onChange={(e) => {
                const siguiente = e.target.value as TipoMovimiento;
                if (esAjuste || siguiente === "AJUSTE") setCantidad("");
                setTipo(siguiente);
              }}
            >
              <option value="ENTRADA">Entrada</option>
              <option value="SALIDA">Salida</option>
              <option value="DEVOLUCION">Devolución</option>
              {puedeAjustar && <option value="AJUSTE">Ajuste por conteo</option>}
            </select>
          </div>

          <div>
            <label htmlFor="mov-cantidad" className="etiqueta-campo">{esAjuste ? "Stock contado" : "Cantidad"}</label>
            <input
              id="mov-cantidad"
              className="campo"
              type="number"
              min={0}
              step="any"
              value={cantidad}
              onChange={(e) => setCantidad(e.target.value)}
            />
            {(campos.stockContado || campos.cantidad) && (
              <p className="error-campo">{campos.stockContado || campos.cantidad}</p>
            )}
          </div>

          {tipo === "ENTRADA" && (
            <div>
              <label htmlFor="mov-precio" className="etiqueta-campo">Precio unitario</label>
              <input
                id="mov-precio"
                className="campo"
                type="number"
                min={0}
                step="1"
                value={precioUnitario}
                onChange={(e) => setPrecioUnitario(e.target.value)}
              />
            </div>
          )}

          <div className={tipo === "ENTRADA" ? "" : "sm:col-span-2"}>
            <label htmlFor="mov-referencia" className="etiqueta-campo">{esAjuste ? "Referencia del conteo" : "Referencia"}</label>
            <input
              id="mov-referencia"
              className="campo"
              maxLength={80}
              value={referencia}
              onChange={(e) => setReferencia(e.target.value)}
            />
            {campos.referencia && <p className="error-campo">{campos.referencia}</p>}
          </div>

          <div className="sm:col-span-2">
            <label htmlFor="mov-motivo" className="etiqueta-campo">Motivo</label>
            <input
              id="mov-motivo"
              className="campo"
              maxLength={300}
              value={motivo}
              onChange={(e) => setMotivo(e.target.value)}
            />
            {campos.motivo && <p className="error-campo">{campos.motivo}</p>}
          </div>
        </div>

        <div className="flex justify-end gap-2 border-t border-gray-200 pt-3">
          <button type="button" className="boton boton-secundario" onClick={alCerrar} disabled={enviando}>
            Cancelar
          </button>
          <button type="submit" className="boton boton-primario" disabled={enviando}>
            {enviando ? "Guardando…" : "Guardar"}
          </button>
        </div>
      </form>
    </Modal>
  );
}

function mensajeExito({ movimiento: m }: MovimientoRegistrado): string {
  return `Movimiento registrado. Stock de ${m.sku}: ${numero(m.stockPosterior)} ${m.unidadMedida}.`;
}
