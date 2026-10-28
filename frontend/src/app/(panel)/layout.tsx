"use client";

import { Navegacion } from "@/components/Navegacion";
import { ProveedorSesion, useSesion } from "@/lib/sesion";

function Contenido({ children }: { children: React.ReactNode }) {
  const { cargando, sesion } = useSesion();

  if (cargando || !sesion) {
    return <p className="p-6 text-gray-500">Cargando…</p>;
  }

  return (
    <div className="lg:flex">
      <a
        href="#contenido"
        className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:bg-white focus:px-3 focus:py-2"
      >
        Saltar al contenido
      </a>
      <Navegacion />
      <main id="contenido" tabIndex={-1} className="min-w-0 flex-1 p-4 lg:p-6">
        <div className="mx-auto max-w-6xl">{children}</div>
      </main>
    </div>
  );
}

export default function LayoutPanel({ children }: { children: React.ReactNode }) {
  return (
    <ProveedorSesion>
      <Contenido>{children}</Contenido>
    </ProveedorSesion>
  );
}
