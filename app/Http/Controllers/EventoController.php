<?php

namespace App\Http\Controllers;

class EventoController extends Controller
{
    public function index()
    {
        return view('evento.index');
    }

    public function emsIndex()
    {
        return view('eventos_ems.index');
    }

    public function certiIndex()
    {
        return view('eventos_certi.index');
    }

    public function ordiIndex()
    {
        return view('eventos_ordi.index');
    }

    public function contratoIndex()
    {
        return view('eventos_contrato.index');
    }

    public function postalShopperIndex()
    {
        return view('eventos_postal_shopper.index');
    }

    public function siopIndex()
    {
        return view('eventos_siop.index');
    }

    public function tiktokerIndex()
    {
        return view('eventos_tiktoker.index');
    }

    public function despachoIndex()
    {
        return view('eventos_despacho.index');
    }
}

