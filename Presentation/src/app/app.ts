import { Component, HostListener, computed, signal, inject } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { BreakpointObserver, Breakpoints } from '@angular/cdk/layout';
import { map } from 'rxjs';
import { MatToolbarModule } from '@angular/material/toolbar';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { RouterModule, RouterOutlet } from '@angular/router';
import { MatMenuModule } from '@angular/material/menu';
import { MatSidenavModule } from '@angular/material/sidenav';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatDividerModule } from '@angular/material/divider';
import { MatListModule } from '@angular/material/list';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatTableModule } from '@angular/material/table';
import { AuthService } from './shared/services/auth.service';
import { Roles } from './shared/models/roles';

type MenuItem = {
  label : string;
  icon : string;
  route : string;
  rol : number[];
}

@Component({
  selector: 'app-root',
  imports: [RouterOutlet, RouterModule,
    MatToolbarModule, MatMenuModule, MatSidenavModule, MatCheckboxModule, 
    MatFormFieldModule, MatIconModule, MatDividerModule, MatListModule,
    MatTableModule, MatTooltipModule, //LoadingCompmonent

  ],
  templateUrl: './app.html',
  styleUrl: './app.css'
})
export class App {
  protected readonly title = signal('Presentation');
  protected readonly authService = inject(AuthService);
    private readonly breakpointObserver = inject(BreakpointObserver);

  // true cuando el dispositivo es móvil (pantalla angosta, < 960px)
  protected readonly isMobile = toSignal(
    this.breakpointObserver
      .observe([Breakpoints.XSmall, Breakpoints.Small])
      .pipe(map(result => result.matches)),
    { initialValue: false }
  );
  // Nombre del rol del usuario autenticado (se muestra en el menú lateral)
  protected readonly nombreRol = computed(() =>
    ({1: 'Administrador', 2: 'Médico', 3: 'Paciente'} as Record<number, string>)[this.authService.userActualS().rol_id] ?? ''
  );
  private readonly todosLosItems: MenuItem[] = [
    {label: 'Inicio', icon: 'home', route: 'home', rol: [Roles.Admin, Roles.Medico, Roles.Paciente]},
    {label: 'Citas', icon: 'calendar_month', route: 'citas', rol: [Roles.Admin, Roles.Medico, Roles.Paciente]},
    {label: 'Médicos', icon: 'stethoscope', route: 'medico', rol: [Roles.Admin]},
    {label: 'Pacientes', icon: 'person', route: 'paciente', rol: [Roles.Admin]},
    {label: 'Administrativos', icon: 'admin_panel_settings', route: 'admin', rol: [Roles.Admin]},
  ];
  // Solo las opciones que corresponden al rol del usuario
  menuItems = computed(() =>
    this.todosLosItems.filter(item => item.rol.includes(this.authService.userActualS().rol_id))
  );
  @HostListener("window:beforeunload") unloadHandler() {
    this.loggout()
  }
  loggout(){
    this.authService.loggout();
  }
/*   logeado() : boolean {
    return this.authService.isLoggedIn(); //ponerlo directo en el html
  } */
}
