"use client";

import { useCallback, useEffect, useState } from "react";
import { api, ErrorApi, type Categoria } from "@/lib/api";
import { numero } from "@/lib/formato";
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

interface Formulario {
  nombre: string;
  descripcion: string;
  activo: boolean;
}

const VACIO: Formulario = { nombre: "", descripcion: "", activo: true };

export default function PaginaCategorias() {
  const { esAdministrador } = useSesion();
  const { mensaje, setMensaje } = useMensaje();
  const [datos, setDatos] = useState<Categoria[] | null>(null);
  const [errorCarga, setErrorCarga] = useState<string | null>(null);

  const [formulario, setFormulario] = useState<Formulario | null>(null);
  const [editando, setEditando] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [campos, setCampos] = useState<Record<string, string>>({});
  const [guardando, setGuardando] = useState(false);

  const cargar = useCallback(async () => {
    setErrorCarga(null);
    try {
      setDatos(await api<Categoria[]>("/categorias"));
    } catch (e) {
      setErrorCarga(e instanceof ErrorApi ? e.message : "No se pudieron cargar las categorías.");
    }
  }, []);

  useEffect(() => {
    void cargar();
  }, [cargar]);

  function abrir(categoria: Categoria | null) {
    setEditando(categoria?.id ?? null);
    setFormulario(
      categoria
        ? { nombre: categoria.nombre, descripcion: categoria.descripcion ?? "", activo: categoria.activo }
        : VACIO,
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
    try {
      await api<Categoria>(editando === null ? "/categorias" : `/categorias/${editando}`, {
        metodo: editando === null ? "POST" : "PUT",
        cuerpo: {
          nombre: formulario.nombre,
          descripcion: formulario.descripcion.trim() || null,
          activo: formulario.activo,
        },
      });
      setMensaje(editando === null ? "Categoría creada." : "Categoría actualizada.");
      setFormulario(null);
      await cargar();
    } catch (e) {
      setError(e instanceof ErrorApi ? e.message : "No se pudo guardar.");
      setCampos(e instanceof ErrorApi ? e.campos ?? {} : {});
    } finally {
      setGuardando(false);
    }
  }

  async function eliminar(categoria: Categoria) {
    if (!window.confirm(`¿Eliminar la categoría "${categoria.nombre}"?`)) return;
    try {
      const r = await api<{ mensaje: string }>(`/categorias/${categoria.id}`, { metodo: "DELETE" });
      setMensaje(r.mensaje);
      await cargar();
    } catch (e) {
      setErrorCarga(e instanceof ErrorApi ? e.message : "No se pudo eliminar.");
    }
  }

  if (errorCarga && !datos) return <Aviso>{errorCarga}</Aviso>;
  if (!datos) return <Cargando />;

  return (
    <>
      <Encabezado titulo="Categorías">
        {esAdministrador && (
          <button type="button" className="boton boton-primario" onClick={() => abrir(null)}>
            Nueva categoría
          </button>
        )}
      </Encabezado>

      {errorCarga && <div className="mb-3"><Aviso>{errorCarga}</Aviso></div>}

      <Tabla cabeceras={["Nombre", "Descripción", "Productos", "Estado", ""]} numericas={["Productos"]}>
        {datos.map((c) => (
          <tr key={c.id}>
            <td>{c.nombre}</td>
            <td className="ajustar text-gray-600">{c.descripcion ?? ""}</td>
            <td className="num">{numero(c.totalProductos)}</td>
            <td>
              <Etiqueta tono={c.activo ? "exito" : "neutro"}>{c.activo ? "Activa" : "Inactiva"}</Etiqueta>
            </td>
            <td>
              {esAdministrador && (
                <AccionesTabla
                  acciones={[
                    { id: "editar", etiqueta: "Editar", ejecutar: () => abrir(c) },
                    { id: "eliminar", etiqueta: "Eliminar", ejecutar: () => void eliminar(c), peligro: true },
                  ]}
                />
              )}
            </td>
          </tr>
        ))}
      </Tabla>

      {formulario && (
        <Modal
          titulo={editando === null ? "Nueva categoría" : "Editar categoría"}
          alCerrar={() => !guardando && setFormulario(null)}
          ancho="max-w-md"
        >
          <form onSubmit={guardar} className="space-y-3" noValidate>
            {error && <Aviso>{error}</Aviso>}

            <div>
              <label htmlFor="cat-nombre" className="etiqueta-campo">Nombre</label>
              <input
                id="cat-nombre"
                className="campo"
                maxLength={120}
                autoFocus
                value={formulario.nombre}
                onChange={(e) => setFormulario({ ...formulario, nombre: e.target.value })}
              />
              {campos.nombre && <p className="error-campo">{campos.nombre}</p>}
            </div>

            <div>
              <label htmlFor="cat-descripcion" className="etiqueta-campo">Descripción</label>
              <textarea
                id="cat-descripcion"
                className="campo"
                rows={3}
                maxLength={400}
                value={formulario.descripcion}
                onChange={(e) => setFormulario({ ...formulario, descripcion: e.target.value })}
              />
            </div>

            <label className="flex items-center gap-2">
              <input
                type="checkbox"
                checked={formulario.activo}
                onChange={(e) => setFormulario({ ...formulario, activo: e.target.checked })}
              />
              Activa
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

      <Notificacion mensaje={mensaje} />
    </>
  );
}
