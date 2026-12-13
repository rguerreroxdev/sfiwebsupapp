<?php
//-----------------------------------------------

session_start();

require_once("../../../../inc/includes.inc.php");
require_once("../../../../inc/class/Empresa.php");
require_once("../../../../inc/class/RptsFacturacion.php");
require_once("../../../../inc/class/Usuario.php");
require_once("../../../../inc/class/Sucursales.php");

//-----------------------------------------------

$conn = new SQLSrvBD(DB_SERVER, DB_DATABASE, DB_USER, DB_PASSWORD);
$conn->conectar();

//-----------------------------------------------

$usuarioId = isset($_GET["u"]) && trim($_GET["u"]) != "" ? $_GET["u"] : -1;
$sucursalId = isset($_GET["s"]) && trim($_GET["s"]) != "" ? $_GET["s"] : -1;
$vendedorId = isset($_GET["v"]) && trim($_GET["v"]) != "" ? $_GET["v"] : -1;
$fechaInicial = isset($_GET["fi"]) && trim($_GET["fi"]) != "" ? $_GET["fi"] : '25000101';
$fechaFinal = isset($_GET["ff"]) && trim($_GET["ff"]) != "" ? $_GET["ff"] : '25000101';

$fechaInicial = str_replace("-", "", $fechaInicial);
$fechaFinal = str_replace("-", "", $fechaFinal);

// Validar si existe el usuario
$objUsuario = new Usuario($conn);
$objUsuario->getById($usuarioId);

if ($objUsuario->usuarioId == -1)
{
    header("Location: /?mod=error404");
}

//-----------------------------------------------

// Cargar la librería para generar archivo de Excel
require '../../../../libs/simplexlsxgen/SimpleXLSXGen.php';
use Shuchkin\SimpleXLSXGen;

// Obtener datos
$objReportes = new RptsFacturacion($conn);
$datos = $objReportes->clientesConDatosDeContactoYVentas($fechaInicial, $fechaFinal, $sucursalId, $vendedorId, $usuarioId);

// Crear el arreglo de datos que se mostrará en Excel
$data = array();

// Datos del reporte
$fechaDeEmision = new DateTime();
$objEmpresa = new Empresa($conn);
$objEmpresa->getDatos();
$objSucursal = new Sucursales($conn);
$objSucursal->getById($sucursalId);
$empresa = $objEmpresa->nombre;
$sucursal = $sucursalId == -1 ? "All" : $objSucursal->nombre;
$objUsuario->getById($vendedorId);
$vendedor = $vendedorId == -1 ? "All" : $objUsuario->nombreCompleto;

$fechaInicial = substr($fechaInicial, 4, 2) . "-" . substr($fechaInicial, 6, 2) . "-" . substr($fechaInicial, 0, 4);
$fechaFinal = substr($fechaFinal, 4, 2) . "-" . substr($fechaFinal, 6, 2) . "-" . substr($fechaFinal, 0, 4);

array_push($data, ["<b>Customers with contact details and sales</b>"]);
array_push($data, ["<b>" . $empresa . "</b>"]);
array_push($data, ["Date:", "<left>" . $fechaDeEmision->format("m-d-Y") . "</left>"]);
array_push($data, ["Store:", $sucursal]);
array_push($data, ["Salesperson:", $vendedor]);
array_push($data, ["From :", "<left>" . $fechaInicial . "</left>"]);
array_push($data, ["To :", "<left>" . $fechaFinal . "</left>"]);
array_push($data, [""]);

// Agregando las filas de datos
$conteoDeClientes = 0;
$clienteActual = "";
foreach($datos as $dato)
{
    if ($dato["CLIENTECODIGO"] != $clienteActual)
    {
        if ($conteoDeClientes > 0)
        {
            array_push($data, [""]);
        }

        $conteoDeClientes++;
        $clienteActual = $dato["CLIENTECODIGO"];

        // Encabezado de filas de datos
        array_push($data, [
            "<style bgcolor=\"#D9EAD3\"><right><b>#</b></right></style>",
            "<style bgcolor=\"#D9EAD3\"><b>Customer</b></style>",
            "<style bgcolor=\"#D9EAD3\"><b>Phone number</b></style>",
            "<style bgcolor=\"#D9EAD3\"><b>Email</b></style>",
            "<style bgcolor=\"#D9EAD3\"></style>",
            "<style bgcolor=\"#D9EAD3\"></style>"
        ]);

        // Datos del cliente
        array_push($data, [
            "<b>" . $conteoDeClientes . "</b>",
            $dato["CLIENTECODIGO"] . " - " . $dato["CLIENTENOMBRE"],
            trim($dato["CLIENTETELEFONO"]) == "" ? "<left>N/A</left>" : "<left>" . $dato["CLIENTETELEFONO"] . "</left>",
            trim($dato["CLIENTECORREOELECTRONICO"]) == "" ? "N/A" : $dato["CLIENTECORREOELECTRONICO"]
        ]);

        // Encabezado de filas de ventas
        array_push($data, [
            "",
            "<style bgcolor=\"#E2E7E0\"><b>Sale date</b></style>",
            "<style bgcolor=\"#E2E7E0\"><b>Store</b></style>",
            "<style bgcolor=\"#E2E7E0\"><b>Salesperson</b></style>",
            "<style bgcolor=\"#E2E7E0\"><b>Product code</b></style>",
            "<style bgcolor=\"#E2E7E0\"><b>Product name</b></style>"
        ]);
    }

    // Filas de ventas
    array_push($data, [
        "",
        "<left>" . str_replace('/', '-', $dato["FECHAFORMATEADA"]) . "</left>",
        $dato["SUCURSALNOMBRE"],
        $dato["VENDEDOR"],
        $dato["CODIGODEPRODUCTO"],
        $dato["PRODUCTO"]
    ]);
}

// Mostrar total de ítems
array_push($data, [""]);
array_push($data, [
    "Total customers: " . $conteoDeClientes
]);

// Crear el archivo de Excel
$xlsx = SimpleXLSXGen::fromArray($data);

// Definir el ancho de las columnas
$xlsx->setColWidth(1, 13); // #
$xlsx->setColWidth(2, 30); // Customer
$xlsx->setColWidth(3, 30); // Phone number
$xlsx->setColWidth(4, 30); // Email
$xlsx->setColWidth(5, 15); // Product code
$xlsx->setColWidth(6, 70); // Product name

// Enviar el archivo al navegador para descarga
$xlsx->downloadAs('Customers with contact details and sales.xlsx');