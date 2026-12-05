"use client";

import { Children, isValidElement, useEffect, useId, useMemo, useRef, useState } from "react";
import { createPortal } from "react-dom";

export function Encabezado({ titulo, children }: { titulo: string; children?: React.ReactNode }) {
  return (
    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
      <h1 className="text-xl font-semibold text-gray-900">{titulo}</h1>
      {children && <div className="flex flex-wrap gap-2">{children}</div>}
    </div>
  );
}

export function Indicador({ rotulo, valor, alerta = false }: {
  rotulo: string; valor: string; alerta?: boolean;
}) {
  return (
    <div className="tarjeta px-4 py-3">
      <div className="text-xs text-gray-500">{rotulo}</div>
      <div className={`mt-1 text-xl font-semibold tabular-nums ${alerta ? "text-red-700" : "text-gray-900"}`}>
        {valor}
      </div>
    </div>
  );
}

const TONOS = {
  neutro: "bg-gray-100 text-gray-700",
  exito: "bg-green-100 text-green-800",
  aviso: "bg-amber-100 text-amber-800",
  peligro: "bg-red-100 text-red-800",
  info: "bg-blue-100 text-blue-800",
} as const;

export function Etiqueta({ children, tono = "neutro" }: {
  children: React.ReactNode; tono?: keyof typeof TONOS;
}) {
  return <span className={`etiqueta ${TONOS[tono]}`}>{children}</span>;
}

export interface PaginacionRemota {
  pagina: number;
  totalPaginas: number;
  totalElementos: number;
  porPagina: number;
  alCambiarPagina: (pagina: number) => void;
  alCambiarPorPagina: (cantidad: number) => void;
}

/**
 * Tabla con búsqueda y paginación. Con `paginacion` ambas se hacen en el backend.
 */
export function Tabla({ cabeceras, numericas = [], children, filtros, paginacion,
  valorBusqueda, alCambiarBusqueda, placeholderBusqueda = "Buscar" }: {
  cabeceras: string[];
  numericas?: string[];
  children: React.ReactNode;
  filtros?: React.ReactNode;
  paginacion?: PaginacionRemota;
  valorBusqueda?: string;
  alCambiarBusqueda?: (valor: string) => void;
  placeholderBusqueda?: string;
}) {
  const filas = useMemo(() => Children.toArray(children), [children]);
  const [texto, setTexto] = useState("");
  const [paginaLocal, setPaginaLocal] = useState(0);
  const [cantidadLocal, setCantidadLocal] = useState(25);

  const remota = valorBusqueda !== undefined && alCambiarBusqueda !== undefined;
  const busqueda = remota ? valorBusqueda : texto;
  const aguja = busqueda.trim().toLocaleLowerCase("es-CL");

  const filtradas = useMemo(
    () => (remota || !aguja ? filas : filas.filter((f) => textoDe(f).toLocaleLowerCase("es-CL").includes(aguja))),
    [filas, aguja, remota],
  );

  const porPagina = paginacion?.porPagina ?? cantidadLocal;
  const totalPaginas = Math.max(paginacion?.totalPaginas ?? Math.ceil(filtradas.length / porPagina), 1);
  const pagina = paginacion?.pagina ?? Math.min(paginaLocal, totalPaginas - 1);
  const visibles = paginacion ? filtradas : filtradas.slice(pagina * porPagina, (pagina + 1) * porPagina);
  const total = paginacion?.totalElementos ?? filtradas.length;
  const desde = total === 0 ? 0 : pagina * porPagina + 1;
  const hasta = Math.min(pagina * porPagina + visibles.length, total);

  function irA(nueva: number) {
    const segura = Math.max(0, Math.min(nueva, totalPaginas - 1));
    if (paginacion) paginacion.alCambiarPagina(segura);
    else setPaginaLocal(segura);
  }

  function cambiarCantidad(cantidad: number) {
    if (paginacion) paginacion.alCambiarPorPagina(cantidad);
    else {
      setCantidadLocal(cantidad);
      setPaginaLocal(0);
    }
  }

  return (
    <div className="tarjeta">
      <div className="flex flex-wrap items-center gap-2 border-b border-gray-200 p-2">
        <input
          type="search"
          className="campo sm:!w-64"
          placeholder={placeholderBusqueda}
          aria-label="Buscar"
          value={busqueda}
          onChange={(e) => {
            if (remota) alCambiarBusqueda(e.target.value);
            else setTexto(e.target.value);
            setPaginaLocal(0);
          }}
        />
        {filtros}
      </div>

      <div className="overflow-x-auto">
        <table className="tabla">
          <thead>
            <tr>
              {cabeceras.map((c, i) => (
                <th key={`${c}-${i}`} className={numericas.includes(c) ? "num" : undefined}>{c}</th>
              ))}
            </tr>
          </thead>
          <tbody>{visibles}</tbody>
        </table>
      </div>

      {visibles.length === 0 && (
        <p className="px-3 py-6 text-center text-gray-500">
          {filas.length === 0 && !aguja ? "Sin registros." : "Sin resultados."}
        </p>
      )}

      <div className="flex flex-wrap items-center justify-between gap-2 border-t border-gray-200 px-3 py-2 text-gray-600">
        <span className="tabular-nums">{desde}–{hasta} de {total}</span>
        <div className="flex items-center gap-2">
          <select
            className="campo !w-auto"
            aria-label="Filas por página"
            value={porPagina}
            onChange={(e) => cambiarCantidad(Number(e.target.value))}
          >
            {[10, 25, 50, 100].map((n) => <option key={n} value={n}>{n}</option>)}
          </select>
          <button type="button" className="boton boton-secundario" disabled={pagina === 0} onClick={() => irA(pagina - 1)}>
            Anterior
          </button>
          <span className="tabular-nums">{pagina + 1} / {totalPaginas}</span>
          <button type="button" className="boton boton-secundario" disabled={pagina + 1 >= totalPaginas} onClick={() => irA(pagina + 1)}>
            Siguiente
          </button>
        </div>
      </div>
    </div>
  );
}

function textoDe(nodo: React.ReactNode): string {
  if (typeof nodo === "string" || typeof nodo === "number") return String(nodo);
  if (Array.isArray(nodo)) return nodo.map(textoDe).join(" ");
  if (isValidElement<{ children?: React.ReactNode }>(nodo)) return textoDe(nodo.props.children);
  return "";
}

export function Cargando() {
  return <p className="text-gray-500">Cargando…</p>;
}

const AVISOS = {
  peligro: "border-red-200 bg-red-50 text-red-800",
  aviso: "border-amber-300 bg-amber-50 text-amber-900",
  info: "border-gray-300 bg-white text-gray-700",
} as const;

export function Aviso({ children, tono = "peligro" }: {
  children: React.ReactNode; tono?: keyof typeof AVISOS;
}) {
  return (
    <div role="alert" className={`rounded-[3px] border px-3 py-2 ${AVISOS[tono]}`}>
      {children}
    </div>
  );
}

export function useMensaje() {
  const [mensaje, setMensaje] = useState<string | null>(null);
  useEffect(() => {
    if (!mensaje) return;
    const t = setTimeout(() => setMensaje(null), 4000);
    return () => clearTimeout(t);
  }, [mensaje]);
  return { mensaje, setMensaje };
}

export function Notificacion({ mensaje }: { mensaje: string | null }) {
  if (!mensaje) return null;
  return (
    <div role="status" className="fixed bottom-4 right-4 z-50 max-w-sm rounded-[3px] bg-gray-800 px-3 py-2 text-white">
      {mensaje}
    </div>
  );
}

export function Modal({ titulo, alCerrar, children, ancho = "max-w-xl" }: {
  titulo: string; alCerrar: () => void; children: React.ReactNode; ancho?: string;
}) {
  const tituloId = useId();
  const cerrarRef = useRef<HTMLButtonElement>(null);
  const [montado, setMontado] = useState(false);

  useEffect(() => setMontado(true), []);
  // Aparte del efecto de Escape: alCerrar cambia en cada render y el foco se
  // saldría del campo al escribir.
  useEffect(() => {
    if (montado) cerrarRef.current?.focus();
  }, [montado]);
  useEffect(() => {
    if (!montado) return;
    const conEscape = (e: KeyboardEvent) => {
      if (e.key === "Escape") alCerrar();
    };
    window.addEventListener("keydown", conEscape);
    return () => window.removeEventListener("keydown", conEscape);
  }, [alCerrar, montado]);

  if (!montado) return null;

  return createPortal(
    <div
      className="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-black/40 p-4 sm:pt-16"
      role="dialog"
      aria-modal="true"
      aria-labelledby={tituloId}
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) alCerrar();
      }}
    >
      <div className={`w-full rounded-[4px] border border-gray-300 bg-white ${ancho}`}>
        <div className="flex items-center justify-between border-b border-gray-200 px-4 py-2.5">
          <h2 id={tituloId} className="font-semibold text-gray-900">{titulo}</h2>
          <button
            ref={cerrarRef}
            type="button"
            onClick={alCerrar}
            aria-label="Cerrar"
            className="px-1 text-lg leading-none text-gray-500 hover:text-gray-900"
          >
            ×
          </button>
        </div>
        <div className="p-4">{children}</div>
      </div>
    </div>,
    document.body,
  );
}

export interface AccionTabla {
  id: string;
  etiqueta: string;
  ejecutar: () => void;
  deshabilitada?: boolean;
  peligro?: boolean;
}

export function AccionesTabla({ acciones }: { acciones: AccionTabla[] }) {
  if (acciones.length === 0) return null;
  return (
    <div className="flex justify-end gap-3 whitespace-nowrap">
      {acciones.map((a) => (
        <button
          key={a.id}
          type="button"
          onClick={a.ejecutar}
          disabled={a.deshabilitada}
          className={`hover:underline disabled:text-gray-400 disabled:no-underline ${
            a.peligro ? "text-red-700" : "text-acento"
          }`}
        >
          {a.etiqueta}
        </button>
      ))}
    </div>
  );
}
