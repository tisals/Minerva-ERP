@extends('errors::minimal')

{{-- La vista del framework usa __('Not Found'), y APP_LOCALE es `en` en este
     proyecto (lang/ solo trae `es`). El resto de la interfaz esta en espanol,
     asi que el mensaje se fija aca en vez de depender de la traduccion. --}}
@section('title', 'Página no encontrada')
@section('code', '404')
@section('message', 'Página no encontrada')
