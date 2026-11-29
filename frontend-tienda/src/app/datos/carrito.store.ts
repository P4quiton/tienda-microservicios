import {
  Injectable,
  computed,
  effect,
  inject,
  signal,
} from '@angular/core';

import { ItemCarrito } from './models';
import { TIENDA_DATOS } from './tienda-datos';
import { SESION_UI } from './sesion-ui';

@Injectable({ providedIn: 'root' })
export class CarritoStore {
  private readonly datos = inject(TIENDA_DATOS);
  private readonly sesion = inject(SESION_UI);

  private readonly estado = signal<{
    usuarioId: string | null;
    items: ItemCarrito[];
  }>({
    usuarioId: null,
    items: [],
  });

  private revision = 0;

  readonly items = computed(() => {
    const usuarioId = this.sesion.usuario()?.id ?? null;
    const estado = this.estado();

    return usuarioId !== null &&
      estado.usuarioId === usuarioId
      ? estado.items
      : [];
  });

  readonly unidades = computed(() =>
    this.items().reduce((a, i) => a + i.cantidad, 0),
  );

  constructor() {
    effect(() => {
      const usuarioId = this.sesion.usuario()?.id;

      this.limpiarLocal();

      if (usuarioId) {
        void this.refrescar().catch(() => undefined);
      }
    });
  }

  async refrescar(): Promise<void> {
    const usuarioId = this.sesion.usuario()?.id;

    if (!usuarioId) {
      this.limpiarLocal();
      return;
    }

    const revision = ++this.revision;
    const items = await this.datos.carrito();

    if (
      revision === this.revision &&
      this.sesion.usuario()?.id === usuarioId
    ) {
      this.estado.set({ usuarioId, items });
    }
  }

  async agregar(
    producto_id: string,
    cantidad = 1,
  ): Promise<void> {
    const usuarioId = this.sesion.usuario()?.id;

    if (!usuarioId) {
      throw new Error('Inicia sesion para continuar.');
    }

    const revision = ++this.revision;

    const items = await this.datos.agregarAlCarrito({
      producto_id,
      cantidad,
    });

    if (
      revision === this.revision &&
      this.sesion.usuario()?.id === usuarioId
    ) {
      this.estado.set({ usuarioId, items });
    }
  }

  limpiarLocal(): void {
    this.revision++;

    this.estado.set({
      usuarioId: null,
      items: [],
    });
  }
}
