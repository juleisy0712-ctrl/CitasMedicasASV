import { Component, computed, inject } from '@angular/core';
import { MatIconModule } from '@angular/material/icon';
import { AuthService } from '../../shared/services/auth.service';
import { Roles } from '../../shared/models/roles';

@Component({
  imports: [MatIconModule],
  selector: 'app-home',
  styleUrl: './home.css',
  templateUrl: './home.html',
})
export class Home {
  protected readonly authService = inject(AuthService);

  // Mensaje de bienvenida según el rol del usuario
  protected readonly descripcion = computed(() => {
    switch (this.authService.userActualS().rol_id) {
      case Roles.Medico:
        return 'En Citas encontrará su agenda y podrá marcar las citas como atendidas.';
      case Roles.Paciente:
        return 'En Citas puede consultar sus citas y cancelarlas con anticipación.';
      default:
        return '';
    }
  });
}
