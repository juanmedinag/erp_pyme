"use client";

import { useCallback, useEffect, useState } from "react";
import { api, ErrorApi, type Categoria, type Pagina, type Producto } from "@/lib/api";
import { numero, pesos } from "@/lib/formato";
import { useSesion } from "@/lib/sesion";
import {
  AccionesTabla,
  Aviso,
  Cargando,
  Encabezado,
  Etiqueta,
  Modal,
  Notificacion,
  Tabla,
  useMensaje,
} from "@/components/ui";
import { FormularioMovimiento } from "@/components/FormularioMovimiento";

interface Formulario {
  idCategoria: string;
  sku: string;
  nombre: string;
  descripcion: string;
  unidadMedida: string;
  stockInicial: string;
  puntoReorden: string;
  precioCompra: string;
  precioVenta: string;
  activo: boolean;
}

const VACIO: Formulario = {
  idCategoria: "",
  sku: "",
  nombre: "",
  descripcion: "",
  unidadMedida: "UN",
  stockInicial: "0",
  puntoReorden: "0",
  precioCompra: "0",
  precioVenta: "0",
  activo: true,
};

function estado(p: Producto): { texto: string; tono: "neutro" | "aviso" | "peligro" | "exito" } {
  if (!p.activo) return { texto: "Inactivo", tono: "neutro" };
  if (p.requiereReposicion) return p.stockActual === 0 ? { texto: "Sin stock", tono: "peligro" } : { texto: "Reponer", tono: "aviso" };
  return { texto: "Activo", tono: "exito" };
}

export default function PaginaProductos() {
  const { esAdministrador } = useSesion();
  const { mensaje, setMensaje } = useMensaje();

  const [datos, setDatos] = useState<Pagina<Producto> | null>(null);
  const [categorias, setCategorias] = useState<Categoria[]>([]);
  const [errorCarga, setErrorCarga] = useState<string | null>(null);

  const [texto, setTexto] = useState("");
  const [categoria, setCategoria] = useState("");
  const [soloActivos, setSoloActivos] = useState(false);
  const [bajoReorden, setBajoReorden] = useState(false);
  const [pagina, setPagina] = useState(0);
  const [porPagina, setPorPagina] = useState(25);

  const [formulario, setFormulario] = useState<Formulario | null>(null);
  const [editando, setEditando] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [campos, setCampos] = useState<Record<string, string>>({});
  const [guardando, setGuardando] = useState(false);
  const [movimientoDe, setMovimientoDe] = useState<Producto | null>(null);

  useEffect(() => {
    if (new URLSearchParams(window.location.search).get("bajoReorden") === "1") setBajoReorden(true);
  }, []);

  const cargar = useCallback(async () => {
    setErrorCarga(null);
    const q = new URLSearchParams({
      pagina: String(pagina),
      porPagina: String(porPagina),
      soloActivos: String(soloActivos),
      bajoReorden: String(bajoReorden),
    });
    if (texto.trim()) q.set("texto", texto.trim());
    if (categoria) q.set("categoria", categoria);
    try {
      setDatos(await api<Pagina<Producto>>(`/productos?${q}`));
    } catch (e) {
      setErrorCarga(e instanceof ErrorApi ? e.message : "No se pudo cargar el catálogo.");
    }
  }, [pagina, porPagina, soloActivos, bajoReorden, texto, categoria]);

  useEffect(() => {
    void cargar();
  }, [cargar]);

  useEffect(() => {
    api<Categoria[]>("/categorias").then(setCategorias).catch(() => setCategorias([]));
  }, []);

  function abrir(p: Producto | null) {
    setEditando(p?.id ?? null);
    setFormulario(
      p
        ? {
            idCategoria: String(p.idCategoria),
            sku: p.sku,
            nombre: p.nombre,
            descripcion: p.descripcion ?? "",
            unidadMedida: p.unidadMedida,
            stockInicial: String(p.stockActual),
            puntoReorden: String(p.puntoReorden),
            precioCompra: String(p.precioCompra),
            precioVenta: String(p.precioVenta),
            activo: p.activo,
          }
        : { ...VACIO, idCategoria: categorias[0] ? String(categorias[0].id) : "" },
    );
    setError(null);
    setCampos({});
  }

  async function guardar(evento: React.FormEvent) {
    evento.preventDefault();
    if (!formulario) return;
    setError(null);
    setCampos({});
    setGuardando(true);

    const cuerpo: Record<string, unknown> = {
      idCategoria: Number(formulario.idCategoria),
      sku: formulario.sku,
      nombre: formulario.nombre,
      descripcion: formulario.descripcion.trim() || null,
      unidadMedida: formulario.unidadMedida,
      puntoReorden: Number(formulario.puntoReorden || 0),
      precioCompra: Number(formulario.precioCompra || 0),
      precioVenta: Number(formulario.precioVenta || 0),
      activo: formulario.activo,
    };
    // El stock solo se puede indicar al crear.
    if (editando === null) cuerpo.stockInicial = Number(formulario.stockInicial || 0);

    try {
      await api<Producto>(editando === null ? "/productos" : `/productos/${editando}`, {
        metodo: editando === null ? "POST" : "PUT",
        cuerpo,
      });
      setMensaje(editando === null ? "Producto creado." : "Producto actualizado.");
      setFormulario(null);
      await cargar();
    } catch (e) {
      setError(e instanceof ErrorApi ? e.message : "No se pudo guardar.");
      setCampos(e instanceof ErrorApi ? e.campos ?? {} : {});
    } finally {
      setGuardando(false);
    }
  }

  async function eliminar(p: Producto) {
    if (!window.confirm(`¿Eliminar "${p.nombre}"?`)) return;
    try {
      const r = await api<{ mensaje: string }>(`/productos/${p.id}`, { metodo: "DELETE" });
      setMensaje(r.mensaje);
      await cargar();
    } catch (e) {
      setErrorCarga(e instanceof ErrorApi ? e.message : "No se pudo eliminar.");
    }
  }

  if (errorCarga && !datos) return <Aviso>{errorCarga}</Aviso>;
  if (!datos) return <Cargando />;

  const campo = (clave: keyof Formulario, etiqueta: string, tipo = "text", extra?: React.InputHTMLAttributes<HTMLInputElement>) =>
    formulario && (
      <div>
        <label htmlFor={`prod-${clave}`} className="etiqueta-campo">{etiqueta}</label>
        <input
          id={`prod-${clave}`}
          className="campo"
          type={tipo}
          value={String(formulario[clave])}
          onChange={(e) => setFormulario({ ...formulario, [clave]: e.target.value })}
          {...extra}
        />
        {campos[clave] && <p className="error-campo">{campos[clave]}</p>}
      </div>
    );

  return (
    <>
      <Encabezado titulo="Productos">
        {esAdministrador && (
          <button type="button" className="boton boton-primario" onClick={() => abrir(null)} disabled={categorias.length === 0}>
            Nuevo producto
          </button>
        )}
      </Encabezado>

      {categorias.length === 0 && (
        <div className="mb-3"><Aviso tono="info">Primero crea una categoría.</Aviso></div>
      )}
      {errorCarga && <div className="mb-3"><Aviso>{errorCarga}</Aviso></div>}

      <Tabla
        cabeceras={["SKU", "Nombre", "Categoría", "Stock", "P. reorden", "Precio venta", "Estado", ""]}
        numericas={["Stock", "P. reorden", "Precio venta"]}
        placeholderBusqueda="Buscar por nombre o SKU"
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
            <select
              className="campo !w-auto"
              aria-label="Categoría"
              value={categoria}
              onChange={(e) => {
                setCategoria(e.target.value);
                setPagina(0);
              }}
            >
              <option value="">Todas las categorías</option>
              {categorias.map((c) => <option key={c.id} value={c.id}>{c.nombre}</option>)}
            </select>
            <label className="flex items-center gap-1.5">
              <input
                type="checkbox"
                checked={soloActivos}
                onChange={(e) => {
                  setSoloActivos(e.target.checked);
                  setPagina(0);
                }}
              />
              Solo activos
            </label>
            <label className="flex items-center gap-1.5">
              <input
                type="checkbox"
                checked={bajoReorden}
                onChange={(e) => {
                  setBajoReorden(e.target.checked);
                  setPagina(0);
                }}
              />
              Bajo punto de reorden
            </label>
          </>
        }
      >
        {datos.contenido.map((p) => {
          const e = estado(p);
          return (
            <tr key={p.id}>
              <td>{p.sku}</td>
              <td>{p.nombre}</td>
              <td>{p.categoria}</td>
              <td className={`num ${p.requiereReposicion ? "text-red-700" : ""}`}>
                {numero(p.stockActual)} {p.unidadMedida}
              </td>
              <td className="num">{p.puntoReorden > 0 ? numero(p.puntoReorden) : "—"}</td>
              <td className="num">{pesos(p.precioVenta)}</td>
              <td><Etiqueta tono={e.tono}>{e.texto}</Etiqueta></td>
              <td>
                <AccionesTabla
                  acciones={[
                    { id: "mov", etiqueta: "Movimiento", ejecutar: () => setMovimientoDe(p), deshabilitada: !p.activo },
                    ...(esAdministrador
                      ? [
                          { id: "editar", etiqueta: "Editar", ejecutar: () => abrir(p) },
                          { id: "eliminar", etiqueta: "Eliminar", ejecutar: () => void eliminar(p), peligro: true },
                        ]
                      : []),
                  ]}
                />
              </td>
            </tr>
          );
        })}
      </Tabla>

      {formulario && (
        <Modal
          titulo={editando === null ? "Nuevo producto" : "Editar producto"}
          alCerrar={() => !guardando && setFormulario(null)}
        >
          <form onSubmit={guardar} className="space-y-3" noValidate>
            {error && <Aviso>{error}</Aviso>}

            <div className="grid gap-3 sm:grid-cols-2">
              <div className="sm:col-span-2">{campo("nombre", "Nombre", "text", { maxLength: 200, autoFocus: true })}</div>
              {campo("sku", "SKU", "text", { maxLength: 50 })}
              <div>
                <label htmlFor="prod-categoria" className="etiqueta-campo">Categoría</label>
                <select
                  id="prod-categoria"
                  className="campo"
                  value={formulario.idCategoria}
                  onChange={(e) => setFormulario({ ...formulario, idCategoria: e.target.value })}
                >
                  <option value="">Seleccionar</option>
                  {categorias.map((c) => <option key={c.id} value={c.id}>{c.nombre}</option>)}
                </select>
                {campos.idCategoria && <p className="error-campo">{campos.idCategoria}</p>}
              </div>
              {campo("unidadMedida", "Unidad", "text", { maxLength: 20 })}
              {campo("puntoReorden", "Punto de reorden", "number", { min: 0, step: "any" })}
              {campo("precioCompra", "Precio compra", "number", { min: 0, step: "1" })}
              {campo("precioVenta", "Precio venta", "number", { min: 0, step: "1" })}
              {editando === null && campo("stockInicial", "Stock inicial", "number", { min: 0, step: "any" })}
              <div className="sm:col-span-2">
                <label htmlFor="prod-descripcion" className="etiqueta-campo">Descripción</label>
                <textarea
                  id="prod-descripcion"
                  className="campo"
                  rows={2}
                  maxLength={600}
                  value={formulario.descripcion}
                  onChange={(e) => setFormulario({ ...formulario, descripcion: e.target.value })}
                />
              </div>
            </div>

            <label className="flex items-center gap-2">
              <input
                type="checkbox"
                checked={formulario.activo}
                onChange={(e) => setFormulario({ ...formulario, activo: e.target.checked })}
              />
              Activo
            </label>

            <div className="flex justify-end gap-2 border-t border-gray-200 pt-3">
              <button type="button" className="boton boton-secundario" onClick={() => setFormulario(null)} disabled={guardando}>
                Cancelar
              </button>
              <button type="submit" className="boton boton-primario" disabled={guardando}>
                {guardando ? "Guardando…" : "Guardar"}
              </button>
            </div>
          </form>
        </Modal>
      )}

      {movimientoDe && (
        <FormularioMovimiento
          producto={movimientoDe}
          alCerrar={() => setMovimientoDe(null)}
          alRegistrar={async (aviso) => {
            setMovimientoDe(null);
            setMensaje(aviso);
            await cargar();
          }}
        />
      )}

      <Notificacion mensaje={mensaje} />
    </>
  );
}
