//FECHA                    DEVELOPER                  INCIDENTE
//2026-11-16               Moises Gamez               INC-20261116 Desarrollar pantallas y logica de DEDUCIBLES

// Formatear moneda
function formatoMoneda(valor) {
  return new Intl.NumberFormat("en-US", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(valor);
}

//swal fire parametrizable
function swalFire(_ico, _title, _html) {
  Swal.fire({
    icon: _ico,
    title: _title,
    html: _html,
  });
}

// Agregar fila
function agregarFila(datos = {}) {
  let contador = 0;
  if (revisarDatosGenerales(datosEncabezado())) {
    Swal.fire({
      position: "top-end",
      icon: "error",
      title: "Debes llenar los campos generales, antes de agregar filas!",
      showConfirmButton: false,
      timer: 1500,
    });
    return;
  }

  contador++;
  let desdedu = $("#tipodedux option:selected").text().split("|")[0];

  datos.codigo = desdedu;

  let fila = `
        <tr>
            <td class="text-center numero-fila">${contador}</td>

            <td>
                <input type="text"
                       class="form-control form-control-sm codigo"
                       value="${datos.codigo || ""}"
                       placeholder="Código">
            </td>

            <td>
                <input type="text"
                       class="form-control form-control-sm numero"
                       value="${datos.numero || ""}"
                       placeholder="Número">
            </td>

            <td>
                <input type="text"
                       class="form-control form-control-sm vehiculo"
                       value="${datos.vehiculo || ""}"
                       placeholder="Vehículo">
            </td>

            <td>
                <input type="text"
                       class="form-control form-control-sm descripcion"
                       value="${datos.descripcion || ""}"
                       placeholder="Descripción" readonly>
                <small class="text-muted small descar"></small>
            </td>

            <td align="right">
                <input type="number"
                       class="form-control form-control-sm monto"
                       value="${datos.monto ?? ""}"
                       min="0"
                       step="0.01"
                       placeholder="0.00"
                       oninput="calcularTotal()">
            </td>

            <td class="text-center">
                <button type="button"
                        class="btn-delete"
                        onclick="eliminarFila(this)"
                        title="Eliminar línea">
                    <i class="fas fa-trash-alt"></i>
                </button>
            </td>

        </tr>
    `;

  $("#detalleBody").append(fila);

  actualizarFilas();
}

// Eliminar fila
function eliminarFila(boton) {
  $(boton).closest("tr").remove();

  actualizarFilas();
  calcularTotal();
}

// Actualizar numeración
function actualizarFilas() {
  $("#detalleBody tr").each(function (index) {
    $(this)
      .find(".numero-fila")
      .text(index + 1);
  });
}

// Calcular total
function calcularTotal() {
  let total = 0;
  let cantidad = 0;

  $(".monto").each(function () {
    let valor = parseFloat($(this).val());
    //console.log("valor ", valor);
    if (!isNaN(valor)) {
      total += valor;
    }

    cantidad++;
  });

  let moneda = $("#monedax option:selected").text();

  let simbolo = moneda === "Dolar" ? "$" : "L";

  $("#totalDocumento").text(simbolo + " " + formatoMoneda(total));

  $("#cantidadLineas").text(
    cantidad + (cantidad === 1 ? " línea registrada" : " líneas registradas"),
  );
}

// Cambiar moneda
$("#monedax").on("change", calcularTotal);

// Limpiar formulario
function limpiarFormulario() {
  Swal.fire({
    title: "Desea limpiar los campos de la pantalla?",
    showCancelButton: true,
    confirmButtonText: "Si",
    cancelButtonText: "No",
  }).then((result) => {
    if (result.value) {
      $("#lotex").val("");
      $("#fechax").val(new Date().toISOString().split("T")[0]);
      $("#estadox").val("1");
      $("#proveedorx").val("0");
      $("#tipodedux").val("0");
      $("#aniox").val("");
      $("#monedax").val("0");
      $("#detalleBody").empty();
      //contador = 0;
      calcularTotal();
      $("#lote").focus();
    }
  });
}

function datosEncabezado() {
  return (encabezado = {
    id: $("#cid").val() === "" ? 0 : $("#cid").val(),
    lote: $("#lotex").val(),
    fecha: $("#fechax").val(),
    estado: $("#estadox").val(),
    proveedor: $("#proveedorx").val(),
    tipodedu: $("#tipodedux").val(),
    moneda: $("#monedax").val(),
    anio: $("#aniox").val(),
    archivo: $("#tmpFile").val(), //Este archivo no se guarda solo se recupera de lo guardado cuando se creo el mismo
  });
}

function revisarDatosGenerales(encabezado) {
  let mensaje = "";
  if (!encabezado.lote) mensaje += "Debe ingresar numero de lote.<br/>";
  if (!encabezado.fecha) mensaje += "Debe seleccionar la fecha.<br/>";
  if (!encabezado.proveedor)
    mensaje += "Debe seleccionar el proveedor de seguros.<br/>";
  if (!encabezado.tipodedu) mensaje += "Debe seleccionar tipo deducible.<br/>";
  if (!encabezado.moneda) mensaje += "Debe seleccionar la moneda.<br/>";
  if (!encabezado.anio)
    mensaje += "Debe ingresar el año asi: 2026 o 2025 - 2026.<br/>";
  return mensaje;
}

function archivoPDF() {
  const fileInput = document.getElementById("pdf_file");
  const result = document.getElementById("uploadResult");
  let file = fileInput.files[0];

  //si es crear forzar usuario a subir uno

  //console.log("file: ", fileInput.files.length);
  if (!fileInput.files.length) {
    result.innerHTML = `
            <div class="alert alert-warning">
                Porfavor antes de proseguir seleccione un archivo PDF!
            </div>`;
    Swal.fire({
      icon: "error",
      title: "Seleccione archivo PDF",
      html: "Porfavor antes de proseguir seleccione un archivo PDF!!!",
    });
    return;
  }

  if (file.type !== "application/pdf") {
    result.innerHTML = `
            <div class="alert alert-danger">
                Only PDF files are allowed.
            </div>`;
    Swal.fire({
      icon: "error",
      title: "Error tipo de Archivo",
      html: "El tipo de archivo debe ser PDF!!!",
    });
    return;
  }

  return file;
}

function readonlyObjects() {
  //const elements = document.querySelectorAll("input, textarea");
  const form = document.getElementById("frmEncaDedu");

  if (!form) return;

  form.querySelectorAll("input, textarea").forEach((el) => {
    el.readOnly = true;
  });

  form.querySelectorAll("select, button").forEach((el) => {
    el.disabled = true;
  });
}

function archivoMostrar(file) {
  return `                                    
              <a href="${file}"
                  target="_blank"
                  class="btn btn-success btn-sm mt-2">
                  <i class="fa fa-download"></i>
                  Descargar PDF Aseguradora
              </a>
                `;
}

// Guardar documento (ejemplo)
async function guardarDocumento() {
  const cmd = $("#cid").val() > 0 ? "u" : "c";
  const est = $("#estadox").val();
  const file = archivoPDF();
  const result = document.getElementById("uploadResult");

  let encabezado = datosEncabezado();
  let detalles = [];

  //revisar si tienes acceso de autorizar
  if (est === "2" || est === 2) {
    const permiso = await tienePermiso(205);
    if (permiso.tiene_permiso === 0 || permiso.tiene_permiso === "0") {
      swalFire("error", "🤔 Ummmm...", "No tienes acceso de AUTORIZAR");
      return;
    }
  }

  $("#detalleBody tr").each(function () {
    let fila = $(this);

    detalles.push({
      codigo: fila.find(".codigo").val(),
      numero: fila.find(".numero").val(),
      vehiculo: fila.find(".vehiculo").val(),
      descripcion: fila.find(".descripcion").val(),
      monto: fila.find(".monto").val(),
    });
  });

  let revenca = revisarDatosGenerales(encabezado);
  if (revenca) {
    Swal.fire({
      icon: "error",
      title: "Oops...",
      html: revenca,
    });
    return;
  }

  if (detalles.length === 0) {
    Swal.fire({
      icon: "error",
      title: "Oops...",
      html: "Debes ingresar informacion en el detalle del deducible!",
    });
    return;
  }

  let documento = {
    encabezado: encabezado,
    detalles: detalles,
  };

  //console.log("Documento a guardar:", documento);

  const resp = await apiRequest(
    "deducible/api_dedu.php",
    cmd,
    {
      documento: JSON.stringify(documento),
    },
    file,
  );

  //console.log(resp);
  if (resp) {
    if (resp.pcode === 1) {
      result.innerHTML = archivoMostrar(resp.pfile);

      Swal.fire({
        icon: "success",
        title: "👌 Exito...",
        html: "Documento guardado exitosamente!",
      });
    } else {
      Swal.fire({
        icon: "error",
        title: "🥲 Oops...",
        html: "Hubo un error al guardar el deducible!",
      });
    }
  }

  return;
}

// Fecha actual
$("#fechax").val(new Date().toISOString().split("T")[0]);

//crear la cadena de la descripcion cuando el objeto vehiculo pierde el foco
$(document).on("blur", ".vehiculo", async function () {
  // 1. Get the trimmed value typed by the user
  const valor = $(this).val().trim();

  if (valor) {
    let obj = await buscarVehiculo(valor);
    //console.log(obj);
    if (Object.keys(obj).length > 0) {
      // 2. Find the parent row (<tr>) of this specific input
      const fila = $(this).closest("tr");

      // 3. Find the target field in the same/next cell
      const destino = fila.find(".descripcion");
      const numero = fila.find(".numero");
      const descar = fila.find(".descar");

      // 4. Get the second part of tipo deducible
      let descripcion = $("#tipodedux option:selected").text().split("|")[1];

      // 4. Concatenate only if there is a value; otherwise clear it
      if (valor !== "") {
        destino.val(
          descripcion +
            " RC" +
            numero.val() +
            "/" +
            valor +
            "/" +
            $("#aniox").val(),
        );
        descar.text(
          obj.tipo_vehiculo +
            " " +
            obj.nombre +
            " " +
            obj.modelo +
            " " +
            obj.anio +
            " " +
            obj.color +
            " PLACA: " +
            obj.placa,
        );
      } else {
        destino.val("");
        descar.text("");
      }
    } else {
      Swal.fire({
        position: "top-end",
        icon: "error",
        title: "Este vehiculo no existe!",
        showConfirmButton: false,
        timer: 1500,
      });
      destino.val("");
      $(this).val("");
      //$(this).focus();
      return;
    }
  }
});

//validar que el monto sea mayor a cero
$(document).on("blur", ".monto", function () {
  //obtener el valor del objeto
  const valor = $(this).val().trim();

  if (!valor) {
    Swal.fire({
      position: "top-end",
      icon: "error",
      title: "El monto no puede quedar vacio o ser cero(0).",
      showConfirmButton: false,
      timer: 1500,
    });
    $(this).val(0);
    $(this).focus();
    return;
  }
});

//validar que el #Reclamo no se repita
$(document).on("blur", ".numero", function () {
  const valor = String($(this).val() ?? "").trim();
  if (!valor) return;

  const filaActual = $(this).closest("tr");
  let duplicado = false;

  $("#detalleBody tr").each(function () {
    const fila = $(this);

    // Ignorar el mismo input y comparar los demás valores
    if (fila.is(filaActual)) return;

    const numeroFila = String(fila.find(".numero").val() ?? "").trim();

    if (numeroFila === valor) {
      duplicado = true;
      return false; // Detener .each()
    }
  });

  if (duplicado) {
    Swal.fire({
      position: "top-end",
      icon: "error",
      title: "Este #Reclamo ya fue digitado en otra fila!",
      showConfirmButton: false,
      timer: 1500,
    });

    $(this).val("").focus();
  }
});

async function apiRequest(url, cmd, params = {}, file = null) {
  try {
    const formData = new FormData();

    formData.append("cmd", cmd);

    Object.entries(params).forEach(([key, value]) => {
      formData.append(key, value);
    });

    formData.append("archivo", file);

    const response = await fetch(url, {
      method: "POST",
      body: formData,
      credentials: "same-origin",
    });

    if (!response.ok) {
      throw new Error(`HTTP Error: ${response.status}`);
    }

    const result = await response.json();

    return result;
  } catch (error) {
    console.error("API Request Error:", error);

    return {
      pcode: 0,
      pcmsg: "Unable to communicate with the server.",
      pdata: [],
    };
  }
}

async function buscarVehiculo(codigo) {
  try {
    const resp = await apiRequest("deducible/api_dedu.php", "r", {
      cv: codigo,
    });

    if (resp.pcode === 1) {
      return resp.pdata;
    }

    //console.warn(resp.pcmsg);
    return {};
  } catch (err) {
    console.error("Error buscando vehículo:", err);
    return {};
  }
}

async function buscarDocumento() {
  const codigo = $("#cid").val();
  //console.log("buscarDocumendo CID: ", codigo);
  try {
    const resp = await apiRequest("deducible/api_dedu.php", "r", {
      cid: codigo,
    });

    if (resp.pcode === 1) {
      //console.log(resp.pdata);
      return resp.pdata;
    }

    //console.warn(resp.pcmsg);
    return {};
  } catch (err) {
    console.error("Error buscando vehículo:", err);
    return {};
  }
}

async function llenarFormulario() {
  const result = document.getElementById("uploadResult");
  //si el modo de la pantalla es u, entonces ir a buscar el documento
  const cmd = $("#cmd").val();
  const cid = $("#cid").val();
  if (cmd === "r" && cid > 0) {
    //cambiamos el estado del comando de R(ead) a U(pdate)
    //$("#cmd").val("u");

    //recuperamos los datos
    const response = await buscarDocumento();
    //console.log(response);
    if (response) {
      //llenar datos del encabezado
      $("#lotex").val(response.encabezado.num_lote);
      $("#fechax").val(response.encabezado.fecha);
      $("#estadox").val(response.encabezado.id_estado);
      $("#proveedorx").val(response.encabezado.id_proveedor);
      $("#tipodedux").val(response.encabezado.id_tipodedu);
      $("#monedax").val(response.encabezado.id_moneda);
      $("#aniox").val(response.encabezado.anio);
      $("#tmpFile").val(response.encabezado.archivo);
      const est = response.encabezado.id_estado;

      //si tenemos un archivo previamente cargado lo mostramos
      if ($("#tmpFile").val() !== "" && $("#tmpFile").val() !== "none") {
        result.innerHTML = archivoMostrar(response.encabezado.archivo);
      }
      //llenar datos del detalle
      response.detalle.forEach((el) => {
        datos = {
          codigo: el.cod_deducible,
          numero: el.num_reclamo,
          vehiculo: el.cod_vehiculo,
          descripcion: el.descripcion,
          monto: el.monto,
        };
        agregarFila(datos);
      });
      calcularTotal();

      //si los estados son anulado o autorizado no se puede editar
      if (est === 2 || est === "2" || est === 5 || est === "5") {
        readonlyObjects();
      }

      const permiso = await tienePermiso(207);
      if (permiso.tiene_permiso === 0 || permiso.tiene_permiso === "0") {
        readonlyObjects();
      }
    }
  }
}

async function tienePermiso(perm) {
  try {
    const resp = await apiRequest("deducible/api_dedu.php", "p", {
      permiso: perm,
    });

    //console.log(resp);
    if (resp.pcode === 1 || resp.pcode === 0) {
      return resp.pdata;
    }

    console.warn(resp.pcmsg);
    return {};
  } catch (err) {
    console.error("Error buscando vehículo:", err);
    return {};
  }
}

/*
  FUNCIONES DE LA PANTALLA GRID: deducible_ver.php
*/
function forma_abrir(message, codigo, command) {
  modalwindow2(
    "💵 " + message,
    "deducible/forma_mant.php?cmd=" + command + "&cid=" + codigo,
  );
}

function getFecha() {
  const fecha = new Date();

  const dd = String(fecha.getDate()).padStart(2, "0");
  const mm = String(fecha.getMonth() + 1).padStart(2, "0"); // meses 0-11
  const aa = fecha.getFullYear();
  const hh = String(fecha.getHours()).padStart(2, "0");
  const mi = String(fecha.getMinutes()).padStart(2, "0");
  const ss = String(fecha.getSeconds()).padStart(2, "0");

  return `${dd}${mm}${aa}_${hh}${mi}${ss}`;
}
/*
async function deducible_pdf(codigo) {
  const formData = new FormData();
  formData.append("cid", codigo);

  const response = await fetch("deducible/pdf_dedu.php", {
    method: "POST",
    body: formData,
    credentials: "same-origin",
  });

  //const response = await fetch('deducible/pdf_dedu.php');
  console.log(response);
  if (!response.ok) {
    throw new Error(`Response status: ${response.status}`);
  }

  // Receive PDF as Blob
  const blob = await response.blob();
  console.log(blob);

  if (blob.type !== "application/pdf") {
    throw new Error("The server did not return a valid PDF.");
  }

  // Create temporary download link
  const url = window.URL.createObjectURL(blob);

  const link = document.createElement("a");

  link.href = url;
  link.download = `poliza_deducible_${getFecha()}.pdf`;

  document.body.appendChild(link);

  link.click();

  link.remove();

  window.URL.revokeObjectURL(url);
}*/

async function deducible_pdf(codigo) {
  const formData = new FormData();
  formData.append("cid", codigo);

  const response = await fetch("deducible/pdf_dedu.php", {
    method: "POST",
    body: formData,
    credentials: "same-origin",
  });

  console.log(response);

  if (!response.ok) {
    throw new Error(`Response status: ${response.status}`);
  }

  // Receive PDF as Blob
  const blob = await response.blob();
  console.log(blob);

  if (blob.type !== "application/pdf") {
    throw new Error("The server did not return a valid PDF.");
  }

  // Create temporary PDF URL
  const url = window.URL.createObjectURL(blob);

  // Open PDF in a new browser tab
  const pdfWindow = window.open(url, "_blank");

  if (!pdfWindow) {
    window.URL.revokeObjectURL(url);
    throw new Error("Please allow pop-ups for this website.");
  }

  // Release memory when the PDF tab is closed
  pdfWindow.addEventListener("beforeunload", () => {
    window.URL.revokeObjectURL(url);
  });
}

function getListAuthorize() {
  let detalles = [];

  $("#tablabody tr").each(function () {
    let fila = $(this);

    // Check if the authorization checkbox is selected
    let chk = fila.find(".autoriza").is(":checked");
    let estado = fila.find("td:eq(4)").text().trim();
    console.log("estado: ", estado);

    if (chk && estado !== "Autorizado") {
      detalles.push({
        codigo: fila.find("td:eq(0)").text().trim(),
      });
    }
  });

  //console.log(detalles);

  return detalles;
}

async function autorizar() {
  const documentos = getListAuthorize();
  //console.log(documentos);
  if (documentos.length !== 0) {
    const resp = await apiRequest(
      "deducible/api_dedu.php",
      "u",
      {
        estado: 2,
        documentos: JSON.stringify(documentos),
      },
      null,
    );

    console.log(resp);

    if (resp.pcode === 1) {
      swalFire("success", "👌 Exito", resp.pcmsg);
    } else {
      swalFire("error", "🥲 Algo salio mal", resp.pcmsg);
    }
  } else {
    swalFire(
      "error",
      "🫤 Oops...",
      "Debes marchar al menos una casilla de deducible, para poder autorizar!",
    );
  }
  //refrescamos el grid de la pantalla deducble_ver
  $("#btn-filtro").click();
}

llenarFormulario();
calcularTotal();
