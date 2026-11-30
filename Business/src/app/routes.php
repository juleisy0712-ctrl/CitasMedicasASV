<?php
namespace App\controllers;

use App\Middleware\RoleMiddleware;
use App\Middleware\Roles;
use Slim\Routing\RouteCollectorProxy;

$soloAdmin = new RoleMiddleware([Roles::ADMIN]);
$todos = new RoleMiddleware(Roles::TODOS);

$app->group('/api', function(RouteCollectorProxy $api) use ($soloAdmin, $todos) {
    $api->group('/auth', function(RouteCollectorProxy $endpoint) {
        $endpoint->post('/login', Auth::class . ':login');
        $endpoint->delete('/loggout/{id}', Auth::class . ':loggout');
        $endpoint->patch('/refresh-session/{id}', Auth::class . ':refreshSession');
    });
    $api->group('/medicos', function(RouteCollectorProxy $endpoint) {
        $endpoint->get('[/{id}]', Medico::class . ':read');
        $endpoint->get('/filter/{offset}/{limit}', Medico::class . ':filter');
        $endpoint->post('', Medico::class . ':create');
        $endpoint->put('/{id}', Medico::class . ':update');
        $endpoint->delete('/{id}', Medico::class . ':delete');
    })->add($soloAdmin);
    $api->group('/pacientes', function(RouteCollectorProxy $endpoint) {
        $endpoint->get('[/{id}]', Paciente::class . ':read');
        $endpoint->get('/filter/{offset}/{limit}', Paciente::class . ':filter');
        $endpoint->post('', Paciente::class . ':create');
        $endpoint->put('/{id}', Paciente::class . ':update');
        $endpoint->delete('/{id}', Paciente::class . ':delete');
    })->add($soloAdmin);
    $api->get('/especialidades', Especialidad::class . ':read')->add($soloAdmin);
    $api->group('/administradores', function(RouteCollectorProxy $endpoint) {
        $endpoint->get('[/{id}]', Administrador::class . ':read');
        $endpoint->get('/filter/{offset}/{limit}', Administrador::class . ':filter');
        $endpoint->post('', Administrador::class . ':create');
        $endpoint->put('/{id}', Administrador::class . ':update');
        $endpoint->delete('/{id}', Administrador::class . ':delete');
    })->add($soloAdmin);
    $api->group('/usuarios', function(RouteCollectorProxy $endpoint) use ($soloAdmin) {
        $endpoint->get('/perfil', Usuario::class . ':perfil');
        $endpoint->patch('/password', Usuario::class . ':cambiarPassword');
        $endpoint->patch('/reset-password/{id}', Usuario::class . ':resetPassword')->add($soloAdmin);
    })->add($todos);
    $api->group('/citas', function(RouteCollectorProxy $endpoint) use ($soloAdmin, $todos) {
        // Que la cita sea del médico/paciente lo reviso en el controlador
        $endpoint->get('/filter/{offset}/{limit}', Citas::class . ':filter')->add($soloAdmin);
        $endpoint->get('/mis-citas', Citas::class . ':misCitas')
            ->add(new RoleMiddleware([Roles::MEDICO, Roles::PACIENTE]));
        $endpoint->get('/paciente/{id}', Citas::class . ':readPaciente')->add($todos);
        $endpoint->get('/medico/{id}', Citas::class . ':readMedico')->add($todos);
        $endpoint->post('', Citas::class . ':create')->add($soloAdmin);
        $endpoint->put('/{id}', Citas::class . ':update')->add($soloAdmin);
        $endpoint->patch('/cancel/{id}', Citas::class . ':cancel')
            ->add(new RoleMiddleware([Roles::ADMIN, Roles::PACIENTE]));
        $endpoint->patch('/estado/{id}', Citas::class . ':updateEstado')
            ->add(new RoleMiddleware([Roles::ADMIN, Roles::MEDICO]));
        $endpoint->delete('/{id}', Citas::class . ':delete')->add($soloAdmin);
    });
});
