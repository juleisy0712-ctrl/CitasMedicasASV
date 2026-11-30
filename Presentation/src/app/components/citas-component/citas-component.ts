import { Component, computed, effect, inject, OnInit, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatDatepickerModule } from '@angular/material/datepicker';
import { MAT_DATE_LOCALE, provideNativeDateAdapter } from '@angular/material/core';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatSelectModule } from '@angular/material/select';
import { MatTableModule } from '@angular/material/table';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatTabsModule } from '@angular/material/tabs';
import { Observable } from 'rxjs';
import { CitaService } from '../../shared/services/cita-service';
import { AuthService } from '../../shared/services/auth.service';
import { PrintService } from '../../shared/services/print.service';
import { CitaInput, CitaModel, ETIQUETA_ESTADO, EstadoCita, FiltroCitas } from '../../shared/models/cita-model';
import { Roles } from '../../shared/models/roles';
import { mensajeError } from '../../shared/helpers/mensaje-error';
import { DialogoGeneral } from '../forms/dialogo-general/dialogo-general';
import { FrmCita } from '../forms/frm-cita/frm-cita';

@Component({
  imports: [MatCardModule, MatButtonModule, MatIconModule, MatTableModule, MatDialogModule,
    MatExpansionModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatPaginatorModule,
    MatTooltipModule, MatDatepickerModule, MatTabsModule, DatePipe],
  // Calendario en español con formato dd/mm/aaaa
  providers: [provideNativeDateAdapter(), { provide: MAT_DATE_LOCALE, useValue: 'es-CR' }],
  selector: 'app-citas-component',
  styleUrl: './citas-component.css',
  templateUrl: './citas-component.html',
})
export class CitasComponent implements OnInit {
  protected readonly srvCita = inject(CitaService);
  private readonly srvAuth = inject(AuthService);
  private readonly srvPrint = inject(PrintService);
  private readonly dialog = inject(MatDialog);

  protected readonly etiquetaEstado = ETIQUETA_ESTADO;
  protected readonly estados: EstadoCita[] = ['Programada', 'Completada', 'Cancelada'];

  // ---- Rol del usuario ---------------------------------------------------
  private readonly rol = computed(() => this.srvAuth.userActualS().rol_id);
  protected readonly esAdmin = computed(() => this.rol() === Roles.Admin);
  protected readonly esMedico = computed(() => this.rol() === Roles.Medico);
  protected readonly esPaciente = computed(() => this.rol() === Roles.Paciente);

  protected readonly titulo = computed(() =>
    this.esAdmin() ? 'Gestión de Citas' : this.esMedico() ? 'Mi Agenda' : 'Mis Citas');

  /** Columnas según el rol. */
  protected readonly displayedColumns = computed(() => {
    if (this.esAdmin()) {
      return ['id', 'fecha_hora', 'paciente', 'medico', 'estado', 'motivo', 'botonera'];
    }
    if (this.esMedico()) {
      return ['fecha_hora', 'paciente', 'estado', 'motivo', 'botonera'];
    }
    return ['fecha_hora', 'medico', 'especialidad', 'estado', 'motivo', 'botonera'];
  });

  // ---- Paginación y filtros ----------------------------------------------
  protected readonly pageIndex = signal(0);
  protected readonly pageSize = signal(5);
  protected readonly panelFilterState = signal(false);
  protected readonly filtro = signal<FiltroCitas>({ estado: '', medico_id: '', paciente_id: '', desde: '', hasta: '' });

  // ---- Pestañas Próximas / Historial (Médico y Paciente) --------------------
  protected readonly vista = signal<'proximas' | 'historial'>('proximas');

  private readonly misCitas = computed(() => this.srvCita.misCitas.value()?.data ?? []);

  /** Próximas: Programadas, de la más cercana a la más lejana. */
  protected readonly proximas = computed(() =>
    this.misCitas()
      .filter((c) => c.estado === 'Programada')
      .sort((a, b) => a.fecha_hora.localeCompare(b.fecha_hora)));

  /** Historial: Atendidas y Canceladas, de la más reciente a la más antigua. */
  protected readonly historial = computed(() =>
    this.misCitas()
      .filter((c) => c.estado !== 'Programada')
      .sort((a, b) => b.fecha_hora.localeCompare(a.fecha_hora)));

  private readonly citasDeLaVista = computed(() =>
    this.vista() === 'proximas' ? this.proximas() : this.historial());

  onVista(indice: number): void {
    this.vista.set(indice === 0 ? 'proximas' : 'historial');
    this.pageIndex.set(0);
  }

  /** Filas de la página actual. Admin: paginado en el servidor; Médico/Paciente: en el cliente. */
  protected readonly dataSource = computed<CitaModel[]>(() => {
    if (this.esAdmin()) {
      return this.srvCita.citas.value()?.data ?? [];
    }
    const inicio = this.pageIndex() * this.pageSize();
    return this.citasDeLaVista().slice(inicio, inicio + this.pageSize());
  });

  protected readonly total = computed(() =>
    this.esAdmin()
      ? this.srvCita.citas.value()?.pagination?.total ?? 0
      : this.citasDeLaVista().length);

  protected readonly cargando = computed(() =>
    this.esAdmin() ? this.srvCita.citas.isLoading() : this.srvCita.misCitas.isLoading());

  constructor() {
    // Errores al cargar la tabla
    effect(() => {
      const recurso = this.esAdmin() ? this.srvCita.citas : this.srvCita.misCitas;
      if (recurso.status() === 'error') {
        this.alertar('error', mensajeError(recurso.error(), 'No se pudieron cargar las citas.'));
      }
    });
  }

  ngOnInit(): void {
    if (this.esAdmin()) {
      this.srvCita.cargarListas();
      this.consultar();
    } else {
      this.srvCita.cargarMisCitas();
      this.srvCita.recargar();
    }
  }

  // ---- Consulta ----------------------------------------------------------
  private consultar(): void {
    if (this.esAdmin()) {
      this.srvCita.filtrar(this.pageIndex() * this.pageSize(), this.pageSize(), this.filtro());
    }
  }

  onPage(evento: PageEvent): void {
    this.pageIndex.set(evento.pageIndex);
    this.pageSize.set(evento.pageSize);
    this.consultar();
  }

  onFilterChange(campo: keyof FiltroCitas, valor: string | number | null): void {
    this.filtro.update((f) => ({ ...f, [campo]: valor ?? '' }));
    this.pageIndex.set(0);
    this.consultar();
  }

  onFilterClose(): void {
    this.filtro.set({ estado: '', medico_id: '', paciente_id: '', desde: '', hasta: '' });
    this.pageIndex.set(0);
    this.panelFilterState.set(false);
    this.consultar();
  }

  /** Fechas del filtro como Date para el calendario de rango. */
  protected readonly rangoDesde = computed(() => this.aFechaFiltro(this.filtro().desde));
  protected readonly rangoHasta = computed(() => this.aFechaFiltro(this.filtro().hasta));

  onRango(campo: 'desde' | 'hasta', fecha: Date | null): void {
    this.onFilterChange(campo, fecha ? this.aTextoFecha(fecha) : '');
  }

  private aFechaFiltro(valor?: string): Date | null {
    return valor ? new Date(valor + 'T00:00:00') : null;
  }

  /** Date -> Y-m-d (formato que espera la API). */
  private aTextoFecha(fecha: Date): string {
    const dos = (n: number) => String(n).padStart(2, '0');
    return `${fecha.getFullYear()}-${dos(fecha.getMonth() + 1)}-${dos(fecha.getDate())}`;
  }

  toggleFilterPanel(): void {
    this.panelFilterState.update((abierto) => !abierto);
  }

  /** Texto del estado ("Atendido" para Completada). */
  etiqueta(estado: EstadoCita): string {
    return this.etiquetaEstado[estado];
  }

  // ---- Reglas para mostrar botones ----------------------------------------
  aFecha(fecha: string): Date {
    return new Date(fecha.replace(' ', 'T'));
  }

  yaPaso(cita: CitaModel): boolean {
    return this.aFecha(cita.fecha_hora) <= new Date();
  }

  // ---- Acciones ----------------------------------------------------------
  onCreate(): void {
    this.mostrarFormulario('Nueva Cita');
  }

  onEdit(cita: CitaModel): void {
    this.mostrarFormulario('Modificar Cita', cita);
  }

  private mostrarFormulario(titulo: string, cita?: CitaModel): void {
    const dialogRef = this.dialog.open<FrmCita, unknown, Partial<CitaInput> | false | undefined>(FrmCita, {
      width: '50vw',
      maxWidth: '35rem',
      data: {
        title: titulo,
        data: cita,
        pacientes: this.srvCita.pacientes.value()?.data ?? [],
        medicos: this.srvCita.medicos.value()?.data ?? [],
      },
      disableClose: true,
    });

    dialogRef.afterClosed().subscribe((datos) => {
      if (!datos) {
        return;
      }
      if (Object.keys(datos).length === 0) {
        this.alertar('info', 'No se realizaron cambios.');
        return;
      }
      this.ejecutar(this.srvCita.guardar(datos, cita?.id), cita ? 'Cita modificada' : 'Cita agendada');
    });
  }

  onCancelar(cita: CitaModel): void {
    this.confirmar(`¿Desea cancelar la cita del ${this.textoFecha(cita)}?`, 'Sí, cancelar', () =>
      this.ejecutar(this.srvCita.cancelar(cita.id), 'Cita cancelada'));
  }

  onAtendida(cita: CitaModel): void {
    this.confirmar(`¿Marcar como atendida la cita de ${cita.paciente}?`, 'Sí, atendida', () =>
      this.ejecutar(this.srvCita.cambiarEstado(cita.id, 'Completada'), 'Cita marcada como atendida'));
  }

  onEliminar(cita: CitaModel): void {
    this.confirmar('¿Desea eliminar esta cita cancelada? Esta acción no se puede deshacer.', 'Sí, eliminar', () =>
      this.ejecutar(this.srvCita.eliminar(cita.id), 'Cita eliminada'));
  }

  /** Médico: datos del paciente de una de sus citas (solo lectura). */
  onVerPaciente(cita: CitaModel): void {
    const nacimiento = cita.paciente_fecha_nacimiento;
    this.dialog.open(DialogoGeneral, {
      width: '30rem',
      data: {
        icono: 'person',
        titulo: cita.paciente,
        lineas: [
          { etiqueta: 'Cédula', valor: cita.paciente_cedula ?? '-' },
          { etiqueta: 'Fecha de nacimiento', valor: nacimiento ?? '-' },
          { etiqueta: 'Edad', valor: nacimiento ? `${this.edad(nacimiento)} años` : '-' },
          { etiqueta: 'Teléfono', valor: cita.paciente_telefono || 'No registrado' },
          { etiqueta: 'Motivo de la cita', valor: cita.motivo || 'Sin motivo' },
        ],
        textoAceptar: ' Cerrar ',
      },
    });
  }

  onPrint(): void {
    const columnas = ['Fecha', 'Paciente', 'Médico', 'Estado', 'Motivo'];
    const filas = this.dataSource().map((c) => [
      this.textoFecha(c),
      c.paciente ?? '',
      c.medico ?? '',
      this.etiquetaEstado[c.estado],
      c.motivo ?? '',
    ]);
    this.srvPrint.print(columnas, filas, this.titulo());
  }

  // ---- Utilidades ----------------------------------------------------------
  /** Ejecuta la petición, muestra el resultado y actualiza la tabla sin recargar. */
  private ejecutar(peticion: Observable<unknown>, mensajeExito: string): void {
    peticion.subscribe({
      next: () => {
        this.srvCita.recargar();
        this.alertar('check', mensajeExito);
      },
      error: (error) => this.alertar('error', mensajeError(error, 'No se pudo completar la operación.')),
    });
  }

  private confirmar(texto: string, textoAceptar: string, accion: () => void): void {
    this.dialog.open(DialogoGeneral, {
      width: '30vw',
      minWidth: '18rem',
      maxWidth: '24rem',
      data: { icono: 'help', texto, textoAceptar, textoCancelar: ' No ' },
    }).afterClosed().subscribe((aceptado) => {
      if (aceptado === true) {
        accion();
      }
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

  private textoFecha(cita: CitaModel): string {
    return this.aFecha(cita.fecha_hora).toLocaleString('es-CR', { dateStyle: 'medium', timeStyle: 'short' });
  }

  private edad(fechaNacimiento: string): number {
    const nacimiento = new Date(fechaNacimiento + 'T00:00:00');
    const hoy = new Date();
    let edad = hoy.getFullYear() - nacimiento.getFullYear();
    const cumpleEsteAno = new Date(hoy.getFullYear(), nacimiento.getMonth(), nacimiento.getDate());
    if (hoy < cumpleEsteAno) {
      edad--;
    }
    return edad;
  }
}
