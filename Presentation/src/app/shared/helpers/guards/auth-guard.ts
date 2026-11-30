import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from '../../services/auth.service';

/**
 * Permite entrar a la ruta solo si hay sesión activa y el rol del usuario
 * está en data.roles de la ruta. Sin sesión -> login; sin permiso -> /error403.
 */
export const authGuard: CanActivateFn = (route, state) => {
  const authService = inject(AuthService);
  const router = inject(Router);

  if (!authService.isLoggedIn()) {
    // avisa al backend si había token, limpia la sesión y navega a /login
    authService.loggout();
    return false;
  }

  const rolesPermitidos = route.data?.['roles'] as number[] | undefined;
  if (rolesPermitidos && !rolesPermitidos.includes(authService.userActualS().rol_id)) {
    return router.createUrlTree(['/error403']);
  }

  return true;
};
