"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState } from "react";
import { useSesion } from "@/lib/sesion";

const ENTRADAS = [
  { href: "/", etiqueta: "Inicio" },
  { href: "/productos", etiqueta: "Productos" },
  { href: "/categorias", etiqueta: "Categorías" },
  { href: "/movimientos", etiqueta: "Movimientos" },
];

export function Navegacion() {
  const pathname = usePathname();
  const { sesion, salir } = useSesion();
  const [abierto, setAbierto] = useState(false);

  useEffect(() => setAbierto(false), [pathname]);

  const activa = (href: string) => (href === "/" ? pathname === "/" : pathname.startsWith(href));

  return (
    <>
      <div className="flex items-center justify-between border-b border-gray-300 bg-white px-4 py-2 lg:hidden">
        <span className="font-semibold">ERP Pyme</span>
        <button
          type="button"
          className="boton boton-secundario"
          aria-expanded={abierto}
          aria-controls="menu-lateral"
          onClick={() => setAbierto((v) => !v)}
        >
          Menú
        </button>
      </div>

      {abierto && (
        <button
          type="button"
          aria-label="Cerrar menú"
          className="fixed inset-0 z-30 bg-black/30 lg:hidden"
          onClick={() => setAbierto(false)}
        />
      )}

      <nav
        id="menu-lateral"
        aria-label="Navegación principal"
        className={`fixed inset-y-0 left-0 z-40 flex w-52 flex-col border-r border-gray-300 bg-white
                    lg:sticky lg:top-0 lg:h-screen ${abierto ? "" : "hidden lg:flex"}`}
      >
        <div className="border-b border-gray-200 px-4 py-3 font-semibold">ERP Pyme</div>

        <ul className="flex-1 py-2">
          {ENTRADAS.map((e) => (
            <li key={e.href}>
              <Link
                href={e.href}
                aria-current={activa(e.href) ? "page" : undefined}
                className={`block border-l-2 px-4 py-2 ${
                  activa(e.href)
                    ? "border-acento bg-gray-100 font-medium text-gray-900"
                    : "border-transparent text-gray-700 hover:bg-gray-50"
                }`}
              >
                {e.etiqueta}
              </Link>
            </li>
          ))}
        </ul>

        <div className="border-t border-gray-200 px-4 py-3">
          <div className="truncate text-gray-900">{sesion?.nombre ?? "—"}</div>
          <div className="text-xs text-gray-500">
            {sesion?.rol === "ADMINISTRADOR" ? "Administrador" : "Operador"}
          </div>
          <button type="button" onClick={() => void salir()} className="mt-2 text-acento hover:underline">
            Cerrar sesión
          </button>
        </div>
      </nav>
    </>
  );
}
