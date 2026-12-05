<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tamano de pagina del catalogo y de la busqueda
    |--------------------------------------------------------------------------
    |
    | Cuantos productos trae la pantalla de la caja de golpe, y cuantos trae
    | cada pagina de la busqueda. Son topes de lectura, no paginacion de
    | negocio: la caja carga un catalogo que se ve de un vistazo y busca por
    | paginas cortas.
    |
    */

    'catalog_page_size' => 24,

    'search_page_size' => 24,

    /*
    |--------------------------------------------------------------------------
    | Tamano de pagina de los clientes
    |--------------------------------------------------------------------------
    |
    | Cuantos clientes trae cada pagina de la API de clientes, y cuantos
    | ofrece el selector de la caja. Es un tope de lectura, no una paginacion
    | de negocio: la ficha de un cliente es lo que se lee, y una lista que
    | trae veinticinco clientes es la que entra en una pantalla.
    |
    */

    'customer_page_size' => 25,

    /*
    |--------------------------------------------------------------------------
    | Umbral de stock bajo
    |--------------------------------------------------------------------------
    |
    | Por debajo de este numero de unidades, un producto de la tienda entra
    | en el reporte de stock bajo. Es un tope de LECTURA del reporte, no una
    | regla de negocio del almacen: el reporte es una ayuda para reponer, y
    | el numero que dispara la alerta lo decide quien configura el negocio.
    |
    | El stock que mira el reporte es el REAL (la suma de los lotes
    | disponibles), no el cache de la tienda: el cache es una copia, y una
    | copia puede estar desfasada.
    |
    */

    'low_stock_threshold' => 5,

    /*
    |--------------------------------------------------------------------------
    | La CADUCIDAD del pedido en espera
    |--------------------------------------------------------------------------
    |
    | Cuantos dias de negocio vive un pedido en espera. Vive el dia en que se
    | aparta y el dia siguiente: "vuelvo en un momento" y "vuelvo manana" son
    | los casos reales del mostrador, y a los dos dias lo que queda es basura
    | que ocupa sitio y confunde al cajero.
    |
    | Y POR QUE UN NUMERO Y NO UNA REGLA FIJA: el mostrador de cada negocio
    | es distinto, y el que decide cuanto aguanta un pedido en espera es quien
    | configura el negocio. El numero es DATO, no codigo.
    |
    | Y LA CADUCIDAD NO ES UN TRABAJO: un pedido en espera caducado es un
    | pedido cuya fecha de caducidad ya paso, y se ve al mirarlo. No hace
    | falta un barredor que lo marque.
    |
    */

    'holding_expiry_days' => 1,

];
