import { Component, computed, effect, inject, OnInit, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatTableModule } from '@angular/material/table';
import { MatTooltipModule } from '@angular/material/tooltip';
import { form, FormField } from '@angular/forms/signals';
import { Observable } from 'rxjs';
import { AdministradorService } from '../../shared/services/administrador-service';
import { AuthService } from '../../shared/services/auth.service';
import { PrintService } from '../../shared/services/print.service';
import {
  AdministradorCreateInput, AdministradorModel, AdministradorUpdateInput
} from '../../shared/models/administrador-model';
import { mensajeError } from '../../shared/helpers/mensaje-error';
import { DialogoGeneral } from '../forms/dialogo-general/dialogo-general';
import { FrmAdministrador } from '../forms/frm-administrador/frm-administrador';
import { FrmResetPassword } from '../forms/frm-reset-password/frm-reset-password';

@Component({
  imports: [MatCardModule, MatButtonModule, MatIconModule, MatTableModule, MatDialogModule,
    MatExpansionModule, MatFormFieldModule, MatInputModule, MatPaginatorModule, MatTooltipModule,
    FormField],
  selector: 'app-admin-component',
  styleUrl: './admin-component.css',
  templateUrl: './admin-component.html',
})
export class AdminComponent implements OnInit {
  readonly srvAdministrador = inject(AdministradorService);
  private readonly srvAuth = inject(AuthService);
  private readonly srvPrint = inject(PrintService);
  private readonly dialog = inject(MatDialog);

  displayedColumns: string[] = ['id', 'nombre_completo', 'username', 'botonera'];

  pageIndex = signal(0);
  pageSize = signal(5);
  panelFilterState = signal(false);

  objFilter = signal<{ nombre: string }>({ nombre: '' });
  frmFilter = form(this.objFilter, (s) => {
    s.nombre;
  });

  dataSource = computed<AdministradorModel[]>(() => this.srvAdministrador.administradores.value()?.data ?? []);
  total = computed(() => this.srvAdministrador.administradores.value()?.pagination.total ?? 0);

  constructor() {
    effect(() => {
      if (this.srvAdministrador.administradores.status() === 'error') {
        this.alertar('error', mensajeError(this.srvAdministrador.administradores.error(),
          'No se pudieron cargar los administrativos.'));
      }
    });
  }

  ngOnInit(): void {
    this.filtrar();
  }

  /** RF-03 CA-3: un administrativo no puede eliminarse a sí mismo. */
  esUsuarioActual(administrador: AdministradorModel): boolean {
    return Number(administrador.usuario_id) === Number(this.srvAuth.userActualS().id);
  }

  // ---- Listado, filtro y paginación -------------------------------------------
  private filtrar(): void {
    const nombre = this.objFilter().nombre.trim();
    this.srvAdministrador.filtrar(this.pageIndex() * this.pageSize(), this.pageSize(), nombre ? { nombre } : {});
  }

  onPage(evento: PageEvent): void {
    this.pageIndex.set(evento.pageIndex);
    this.pageSize.set(evento.pageSize);
    this.filtrar();
  }

  onFilterChange(): void {
    this.pageIndex.set(0);
    this.filtrar();
  }

  onFilterClose(): void {
    this.objFilter.set({ nombre: '' });
    this.panelFilterState.set(false);
    this.onFilterChange();
  }

  toggleFilterPanel(): void {
    this.panelFilterState.update((abierto) => !abierto);
  }

  // ---- Acciones ---------------------------------------------------------------
  onCreate(): void {
    this.mostrarDialogo('Nuevo Administrativo');
  }

  onEdit(administrador: AdministradorModel): void {
    this.mostrarDialogo('Editar Administrativo', administrador);
  }

  onDelete(administrador: AdministradorModel): void {
    this.dialog.open(DialogoGeneral, {
      width: '30vw',
      minWidth: '18rem',
      maxWidth: '24rem',
      data: {
        icono: 'help',
        texto: `¿Desea eliminar a ${administrador.nombre_completo}? También se eliminará su usuario.`,
        textoAceptar: ' Sí, eliminar ',
        textoCancelar: ' No ',
      },
    }).afterClosed().subscribe((aceptado) => {
      if (aceptado === true) {
        this.ejecutar(this.srvAdministrador.eliminar(administrador.id!), 'Administrativo eliminado');
      }
    });
  }

  private mostrarDialogo(titulo: string, datos?: AdministradorModel): void {
    const dialogRef = this.dialog.open<FrmAdministrador, unknown,
      AdministradorCreateInput | AdministradorUpdateInput | false | undefined>(FrmAdministrador, {
      width: '50vw',
      maxWidth: '35rem',
      data: { title: titulo, data: datos },
      disableClose: true,
    });

    dialogRef.afterClosed().subscribe((resultado) => {
      if (!resultado) {
        return;
      }
      if (Object.keys(resultado).length === 0) {
        this.alertar('info', 'No se realizaron cambios.');
        return;
      }
      this.ejecutar(this.srvAdministrador.guardar(resultado, datos?.id),
        datos === undefined ? 'Administrativo creado' : 'Administrativo actualizado');
    });
  }

  /** RF-05 CA-5: el Admin asigna una contraseña temporal. */
  onResetPassw(usuarioId: number | undefined, nombre: string): void {
    if (!usuarioId) {
      return;
    }
    this.dialog.open(FrmResetPassword, {
      width: '50vw',
      maxWidth: '30rem',
      data: { usuario_id: usuarioId, nombre },
      disableClose: true,
    }).afterClosed().subscribe((reseteada) => {
      if (reseteada === true) {
        this.dialog.open(DialogoGeneral, {
          width: '30vw',
          minWidth: '18rem',
          maxWidth: '24rem',
          data: { icono: 'check', texto: `Se asignó la contraseña temporal a ${nombre}.`, textoAceptar: ' Aceptar ' },
        });
      }
    });
  }

  onPrint(): void {
    const columnas = ['Id', 'Nombre', 'Usuario'];
    const filas = this.dataSource().map((a) => [a.id?.toString() ?? '', a.nombre_completo, a.username]);
    this.srvPrint.print(columnas, filas, 'Catálogo de administrativos');
  }

  // ---- Utilidades -------------------------------------------------------------
  private ejecutar(peticion: Observable<unknown>, mensajeExito: string): void {
    peticion.subscribe({
      next: () => {
        this.srvAdministrador.recargar();
        this.alertar('check', mensajeExito);
      },
      error: (error) => this.alertar('error', mensajeError(error, 'No se pudo completar la operación.')),
    });
  }

  private alertar(icono: string, texto: string): void {
    this.dialog.open(DialogoGeneral, {
      width: '30vw',
      minWidth: '18rem',
      maxWidth: '24rem',
      data: { icono, texto, textoAceptar: ' Aceptar ' },
    });
  }
}
