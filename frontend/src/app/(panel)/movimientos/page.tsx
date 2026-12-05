"use client";

import { useCallback, useEffect, useState } from "react";
import { api, ErrorApi, type Movimiento, type Pagina, type TipoMovimiento } from "@/lib/api";
import { fechaHora, numero, pesos } from "@/lib/formato";
import { Aviso, Cargando, Encabezado, Etiqueta, Notificacion, Tabla, useMensaje } from "@/components/ui";
import { FormularioMovimiento } from "@/components/FormularioMovimiento";

const TIPO: Record<TipoMovimiento, { texto: string; tono: "exito" | "peligro" | "info" }> = {
  ENTRADA: { texto: "Entrada", tono: "exito" },
  SALIDA: { texto: "Salida", tono: "peligro" },
  DEVOLUCION: { texto: "Devolución", tono: "info" },
  AJUSTE: { texto: "Ajuste", tono: "info" },
};

export default function PaginaMovimientos() {
  const { mensaje, setMensaje } = useMensaje();

  const [datos, setDatos] = useState<Pagina<Movimiento> | null>(null);
  const [errorCarga, setErrorCarga] = useState<string | null>(null);
  const [texto, setTexto] = useState("");
  const [tipo, setTipo] = useState("");
  const [desde, setDesde] = useState("");
  const [hasta, setHasta] = useState("");
  const [pagina, setPagina] = useState(0);
  const [porPagina, setPorPagina] = useState(25);
  const [nuevo, setNuevo] = useState(false);

  const cargar = useCallback(async () => {
    setErrorCarga(null);
    const q = new URLSearchParams({ pagina: String(pagina), porPagina: String(porPagina) });
    if (texto.trim()) q.set("texto", texto.trim());
    if (tipo) q.set("tipo", tipo);
    if (desde) q.set("desde", desde);
    if (hasta) q.set("hasta", hasta);
    try {
      setDatos(await api<Pagina<Movimiento>>(`/movimientos?${q}`));
    } catch (e) {
      setErrorCarga(e instanceof ErrorApi ? e.message : "No se pudieron cargar los movimientos.");
    }
  }, [pagina, porPagina, texto, tipo, desde, hasta]);

  useEffect(() => {
    void cargar();
  }, [cargar]);

  // Desde Inicio se llega con ?nuevo=1 para abrir el formulario directamente.
  // Se quita el parámetro para que al recargar no se vuelva a abrir.
  useEffect(() => {
    const url = new URL(window.location.href);
    if (url.searchParams.get("nuevo") === "1") {
      setNuevo(true);
      url.searchParams.delete("nuevo");
      window.history.replaceState(window.history.state, "", url.pathname + url.search);
    }
  }, []);

  if (errorCarga && !datos) return <Aviso>{errorCarga}</Aviso>;
  if (!datos) return <Cargando />;

  const filtro = (setter: (v: string) => void) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => {
    setter(e.target.value);
    setPagina(0);
  };

  return (
    <>
      <Encabezado titulo="Movimientos">
        <button type="button" className="boton boton-primario" onClick={() => setNuevo(true)}>
          Nuevo movimiento
        </button>
      </Encabezado>

      {errorCarga && <div className="mb-3"><Aviso>{errorCarga}</Aviso></div>}

      <Tabla
        cabeceras={["Fecha", "SKU", "Producto", "Tipo", "Cantidad", "Stock ant.", "Stock post.", "Precio unit.", "Motivo", "Referencia", "Usuario"]}
        numericas={["Cantidad", "Stock ant.", "Stock post.", "Precio unit."]}
        placeholderBusqueda="Buscar producto, motivo o referencia"
        valorBusqueda={texto}
        alCambiarBusqueda={(v) => {
          setTexto(v);
          setPagina(0);
        }}
        paginacion={{
          pagina: datos.pagina,
          totalPaginas: datos.totalPaginas,
          totalElementos: datos.totalElementos,
          porPagina: datos.porPagina,
          alCambiarPagina: setPagina,
          alCambiarPorPagina: (n) => {
            setPorPagina(n);
            setPagina(0);
          },
        }}
        filtros={
          <>
            <select className="campo !w-auto" aria-label="Tipo" value={tipo} onChange={filtro(setTipo)}>
              <option value="">Todos los tipos</option>
              <option value="ENTRADA">Entradas</option>
              <option value="SALIDA">Salidas</option>
              <option value="DEVOLUCION">Devoluciones</option>
              <option value="AJUSTE">Ajustes</option>
            </select>
            <label className="flex items-center gap-1.5">
              Desde
              <input type="date" className="campo !w-auto" value={desde} onChange={filtro(setDesde)} />
            </label>
            <label className="flex items-center gap-1.5">
              Hasta
              <input type="date" className="campo !w-auto" value={hasta} onChange={filtro(setHasta)} />
            </label>
          </>
        }
      >
        {datos.contenido.map((m) => (
          <tr key={m.id}>
            <td className="whitespace-nowrap">{fechaHora(m.creadoEn)}</td>
            <td>{m.sku}</td>
            <td>{m.producto}</td>
            <td><Etiqueta tono={TIPO[m.tipo].tono}>{TIPO[m.tipo].texto}</Etiqueta></td>
            <td className="num">{m.efecto > 0 ? "+" : ""}{numero(m.efecto)}</td>
            <td className="num">{numero(m.stockAnterior)}</td>
            <td className="num">{numero(m.stockPosterior)}</td>
            <td className="num">{m.precioUnitario === null ? "" : pesos(m.precioUnitario)}</td>
            <td className="ajustar">{m.motivo ?? ""}</td>
            <td>{m.referencia ?? ""}</td>
            <td>{m.usuario ?? ""}</td>
          </tr>
        ))}
      </Tabla>

      {nuevo && (
        <FormularioMovimiento
          alCerrar={() => setNuevo(false)}
          alRegistrar={async (aviso) => {
            setNuevo(false);
            setMensaje(aviso);
            await cargar();
          }}
        />
      )}

      <Notificacion mensaje={mensaje} />
    </>
  );
}
