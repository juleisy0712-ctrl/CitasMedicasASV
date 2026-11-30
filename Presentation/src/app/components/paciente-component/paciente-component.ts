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
import { PacienteService } from '../../shared/services/paciente-service';
import { PrintService } from '../../shared/services/print.service';
import { PacienteCreateInput, PacienteModel, PacienteUpdateInput } from '../../shared/models/paciente-model';
import { mensajeError } from '../../shared/helpers/mensaje-error';
import { DialogoGeneral } from '../forms/dialogo-general/dialogo-general';
import { FrmPaciente } from '../forms/frm-paciente/frm-paciente';
import { FrmResetPassword } from '../forms/frm-reset-password/frm-reset-password';

type FilterForm = {
  nombre: string;
  cedula: string;
};

/** Para qué se pidió el paciente por id: editar o ver detalle. */
type AccionPendiente = { id: number; tipo: 'editar' | 'info' } | null;

@Component({
  imports: [MatCardModule, MatButtonModule, MatIconModule, MatTableModule, MatDialogModule,
    MatExpansionModule, MatFormFieldModule, MatInputModule, MatPaginatorModule, MatTooltipModule,
    FormField],
  selector: 'app-paciente-component',
  styleUrl: './paciente-component.css',
  templateUrl: './paciente-component.html',
})
export class PacienteComponent implements OnInit {
  readonly srvPaciente = inject(PacienteService);
  private readonly srvPrint = inject(PrintService);
  private readonly dialog = inject(MatDialog);

  displayedColumns: string[] = ['id', 'cedula', 'nombre_completo', 'fecha_nacimiento', 'telefono', 'botonera'];

  pageIndex = signal(0);
  pageSize = signal(5);
  panelFilterState = signal(false);
  private readonly accion = signal<AccionPendiente>(null);

  objFilter = signal<FilterForm>({ nombre: '', cedula: '' });
  frmFilter = form(this.objFilter, (s) => {
    s.nombre;
    s.cedula;
  });

  dataSource = computed<PacienteModel[]>(() => this.srvPaciente.pacientes.value()?.data ?? []);
  total = computed(() => this.srvPaciente.pacientes.value()?.pagination.total ?? 0);

  constructor() {
    // Cuando llega el paciente pedido por id, abrir el formulario o el detalle
    effect(() => {
      const accion = this.accion();
      const respuesta = this.srvPaciente.pacientePorId;
      if (accion === null) {
        return;
      }

      if (respuesta.status() === 'resolved') {
        const paciente = respuesta.value()?.data;
        if (paciente && paciente.id === accion.id) {
          this.accion.set(null);
          this.srvPaciente.buscarPorId(null);
          accion.tipo === 'editar' ? this.mostrarDialogo('Editar Paciente', paciente) : this.mostrarDetalle(paciente);
        }
      } else if (respuesta.status() === 'error') {
        this.accion.set(null);
        this.srvPaciente.buscarPorId(null);
        this.alertar('error', mensajeError(respuesta.error(), 'No se pudo cargar el paciente.'));
      }
    });

    effect(() => {
      if (this.srvPaciente.pacientes.status() === 'error') {
        this.alertar('error', mensajeError(this.srvPaciente.pacientes.error(), 'No se pudieron cargar los pacientes.'));
      }
    });
  }

  ngOnInit(): void {
    this.filtrarPacientes();
  }

  // ---- Listado, filtros y paginación ----------------------------------------
  private filtrarPacientes(): void {
    const filtro = Object.fromEntries(
      Object.entries(this.objFilter()).filter(([, valor]) => valor.trim() !== '')
    );
    this.srvPaciente.filtrar(this.pageIndex() * this.pageSize(), this.pageSize(), filtro);
  }

  onPage(evento: PageEvent): void {
    this.pageIndex.set(evento.pageIndex);
    this.pageSize.set(evento.pageSize);
    this.filtrarPacientes();
  }

  onFilterChange(): void {
    this.pageIndex.set(0);
    this.filtrarPacientes();
  }

  onFilterClose(): void {
    this.objFilter.set({ nombre: '', cedula: '' });
    this.panelFilterState.set(false);
    this.onFilterChange();
  }

  toggleFilterPanel(): void {
    this.panelFilterState.update((abierto) => !abierto);
  }

  // ---- Acciones --------------------------------------------------------------
  onCreate(): void {
    this.mostrarDialogo('Nuevo Paciente');
  }

  onEdit(id: number): void {
    this.accion.set({ id, tipo: 'editar' });
    this.srvPaciente.buscarPorId(id);
  }

  onInfo(id: number): void {
    this.accion.set({ id, tipo: 'info' });
    this.srvPaciente.buscarPorId(id);
  }

  onDelete(paciente: PacienteModel): void {
    this.dialog.open(DialogoGeneral, {
      width: '30vw',
      minWidth: '18rem',
      maxWidth: '24rem',
      data: {
        icono: 'help',
        texto: `¿Desea eliminar a ${paciente.nombre_completo}? También se eliminará su usuario.`,
        textoAceptar: ' Sí, eliminar ',
        textoCancelar: ' No ',
      },
    }).afterClosed().subscribe((aceptado) => {
      if (aceptado === true) {
        this.ejecutar(this.srvPaciente.eliminar(paciente.id!), 'Paciente eliminado');
      }
    });
  }

  private mostrarDialogo(titulo: string, datos?: PacienteModel): void {
    const dialogRef = this.dialog.open<FrmPaciente, unknown, PacienteCreateInput | PacienteUpdateInput | false | undefined>(FrmPaciente, {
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
      this.ejecutar(this.srvPaciente.guardar(resultado, datos?.id),
        datos === undefined ? 'Paciente creado' : 'Paciente actualizado');
    });
  }

  private mostrarDetalle(paciente: PacienteModel): void {
    this.dialog.open(DialogoGeneral, {
      width: '30rem',
      data: {
        icono: 'person',
        titulo: paciente.nombre_completo,
        lineas: [
          { etiqueta: 'Cédula', valor: paciente.cedula },
          { etiqueta: 'Fecha de nacimiento', valor: paciente.fecha_nacimiento },
          { etiqueta: 'Teléfono', valor: paciente.telefono || 'No registrado' },
          { etiqueta: 'Usuario', valor: paciente.username ?? '-' },
        ],
        textoAceptar: ' Cerrar ',
      },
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
    const columnas = ['Id', 'Cédula', 'Nombre', 'Fecha de nacimiento', 'Teléfono'];
    const filas = this.dataSource().map((p) => [
      p.id?.toString() ?? '',
      p.cedula,
      p.nombre_completo,
      p.fecha_nacimiento,
      p.telefono ?? '',
    ]);
    this.srvPrint.print(columnas, filas, 'Catálogo de pacientes');
  }

  // ---- Utilidades -------------------------------------------------------------
  /** Ejecuta la petición, muestra el resultado y actualiza la tabla sin recargar. */
  private ejecutar(peticion: Observable<unknown>, mensajeExito: string): void {
    peticion.subscribe({
      next: () => {
        this.srvPaciente.recargar();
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
