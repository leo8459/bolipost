@extends('adminlte::page')

@section('title', 'Postal Shopper')

@section('content')
<section class="content container-fluid pt-3">
    <style>
        .ps-wrap{background:#f5f7fb;border-radius:16px;padding:12px}.ps-card{border:0;border-radius:16px;box-shadow:0 10px 24px #00000012;overflow:hidden}.ps-header{background:linear-gradient(90deg,#20539a,#3477c7);color:#fff;padding:18px 20px}.ps-title{font-size:20px;font-weight:800;margin:0 0 3px}.ps-subtitle{color:#dbe7ff;margin:0;font-size:13px}.ps-panel{border:1px solid #e5e7eb;border-radius:14px;padding:18px;margin-bottom:18px;background:#fff}.ps-panel label{font-weight:800;color:#0f172a}.ps-origin{background:#eef2ff;border-color:#c7d2fe;color:#1e3a8a;font-weight:700}.ps-table-wrap{max-height:48vh;overflow:auto}.ps-table-wrap .table{margin:0}.ps-actions{display:flex;gap:8px;flex-wrap:wrap}.ps-actions .btn{border-radius:10px;font-weight:700}.ps-header-back{background:#fff;color:#20539a;border-radius:10px;font-weight:800;padding:8px 14px;text-decoration:none}.ps-header-back:hover{color:#20539a;text-decoration:none;background:#f4f7ff}.ps-alert{border-radius:10px}
    </style>

    <div id="postalShopperAlert"></div>
    <div class="ps-wrap">
        <div class="card ps-card">
            <div class="ps-header d-flex justify-content-between align-items-center">
                <div><h1 class="ps-title">Registro Postal Shopper</h1><p class="ps-subtitle">Registra uno o varios envíos internacionales mediante una prelista.</p></div>
                <a class="ps-header-back" href="{{ route('dashboard') }}">Volver</a>
            </div>
            <div class="card-body">
                <form id="postalShopperForm" action="{{ route('internacional.postal-shopper.store') }}" method="POST">
                    @csrf
                    <div class="ps-panel">
                        <div class="row">
                            <div class="form-group col-lg-3 col-md-6"><label for="psCodigo">Código *</label><input id="psCodigo" class="form-control" maxlength="255" placeholder="Escanea o escribe el código" required></div>
                            <div class="form-group col-lg-2 col-md-6"><label for="psPeso">Peso (kg) *</label><input id="psPeso" class="form-control" type="number" min="0.001" step="0.001" placeholder="0.000" required></div>
                            <div class="form-group col-lg-2 col-md-4"><label for="psCantidad">Cantidad (opcional)</label><input id="psCantidad" class="form-control" type="number" min="1" step="1" placeholder="Opcional"></div>
                            <div class="form-group col-lg-2 col-md-4"><label for="psOrigen">Origen *</label><input id="psOrigen" class="form-control ps-origin" value="{{ $origen }}" readonly required></div>
                            <div class="form-group col-lg-3 col-md-4"><label for="psDestino">Destino *</label><select id="psDestino" class="form-control" required><option value="">Seleccione un destino</option>@foreach($destinos as $destino)<option value="{{ $destino }}">{{ $destino }}</option>@endforeach</select></div>
                            <div class="form-group col-lg-3 col-md-6"><label for="psDireccionOrigen">Dirección de origen (opcional)</label><input id="psDireccionOrigen" class="form-control" maxlength="255" placeholder="Opcional"></div>
                            <div class="form-group col-lg-3 col-md-6"><label for="psDireccionDestinatario">Dirección del destinatario (opcional)</label><input id="psDireccionDestinatario" class="form-control" maxlength="255" placeholder="Opcional"></div>
                            <div class="form-group col-lg-3 col-md-6"><label for="psProvincia">Provincia (opcional)</label><input id="psProvincia" class="form-control" maxlength="255" placeholder="Opcional"></div>
                            <div class="form-group col-lg-3 col-md-6 d-flex align-items-end"><div class="ps-actions mb-3"><button id="psAdd" type="button" class="btn btn-outline-primary">Añadir a prelista</button><button id="psSave" type="button" class="btn btn-primary" disabled>Guardar prelista</button><button id="psClear" type="button" class="btn btn-outline-danger" disabled>Quitar todos</button></div></div>
                        </div>
                    </div>
                </form>

                <div class="ps-panel">
                    <div class="row align-items-end">
                        <div class="form-group col-lg-8 col-md-8 mb-2">
                            <label for="psExcel">Cargar manifiesto Excel (opcional)</label>
                            <input id="psExcel" class="form-control-file d-block" type="file" accept=".xlsx,.xls,.csv">
                            <small class="form-text text-muted">Reconoce S10, Kg, Pzas, Provincia, Ciudad y Dirección. El origen se toma de tu usuario.</small>
                        </div>
                        <div class="form-group col-lg-4 col-md-4 mb-2">
                            <button id="psImport" type="button" class="btn btn-outline-primary" disabled>Cargar Excel a prelista</button>
                        </div>
                    </div>
                </div>

                <div class="card border-0">
                    <div class="card-header bg-light font-weight-bold">Prelista: <span id="psCount">0</span></div>
                    <div class="ps-table-wrap"><table class="table table-sm table-striped"><thead><tr><th>#</th><th>Código</th><th>Origen</th><th>Destino</th><th>Peso</th><th>Cantidad</th><th>Dirección de origen</th><th>Dirección destinatario</th><th>Provincia</th><th>Acción</th></tr></thead><tbody id="psRows"><tr id="psEmpty"><td colspan="10" class="text-center text-muted py-3">Aún no hay registros en la prelista.</td></tr></tbody></table></div>
                </div>
            </div>
        </div>
    </div>
</section>
<script>
(function(){
    const form=document.getElementById('postalShopperForm');
    const fields={codigo:document.getElementById('psCodigo'),peso:document.getElementById('psPeso'),cantidad:document.getElementById('psCantidad'),origen:document.getElementById('psOrigen'),destino:document.getElementById('psDestino'),direccion_de_origen:document.getElementById('psDireccionOrigen'),direccion_destinatario:document.getElementById('psDireccionDestinatario'),provincia:document.getElementById('psProvincia')};
    const rows=document.getElementById('psRows'),count=document.getElementById('psCount'),save=document.getElementById('psSave'),alertBox=document.getElementById('postalShopperAlert');
    const excelInput=document.getElementById('psExcel'),importButton=document.getElementById('psImport');
    const csrf=form.querySelector('input[name="_token"]').value;
    const storageKey=@json('postalShopperPrelista:v1:user:'.$userId);
    const importUrl=@json(route('internacional.postal-shopper.import'));
    const prelista=[];
    try {
        const saved=localStorage.getItem(storageKey);
        const parsed=saved?JSON.parse(saved):[];
        if(Array.isArray(parsed)) parsed.forEach(item=>{
            if(item&&typeof item==='object'&&typeof item.codigo==='string'&&typeof item.origen==='string'&&typeof item.destino==='string'&&Number(item.peso)>0) prelista.push(item);
        });
    } catch(error) {}
    const esc=value=>String(value??'').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch]));
    function message(type,text){alertBox.innerHTML='<div class="alert alert-'+type+' ps-alert">'+esc(text)+'</div>';window.scrollTo({top:0,behavior:'smooth'});}
    function render(){
        rows.innerHTML='';
        if(!prelista.length){rows.innerHTML='<tr><td colspan="10" class="text-center text-muted py-3">Aún no hay registros en la prelista.</td></tr>';}
        prelista.forEach((item,index)=>{const tr=document.createElement('tr');tr.innerHTML='<td>'+(index+1)+'</td><td>'+esc(item.codigo)+'</td><td>'+esc(item.origen)+'</td><td>'+esc(item.destino)+'</td><td>'+esc(item.peso)+'</td><td>'+esc(item.cantidad||'-')+'</td><td>'+esc(item.direccion_de_origen||'-')+'</td><td>'+esc(item.direccion_destinatario||'-')+'</td><td>'+esc(item.provincia||'-')+'</td><td><button type="button" class="btn btn-sm btn-outline-danger" data-remove="'+index+'">Quitar</button></td>';rows.appendChild(tr);});
        count.textContent=String(prelista.length);save.disabled=!prelista.length;document.getElementById('psClear').disabled=!prelista.length;
    }
    function persist(){try{localStorage.setItem(storageKey,JSON.stringify(prelista));}catch(error){message('warning','No se pudo guardar la prelista en este navegador.');}}
    excelInput.addEventListener('change',()=>{importButton.disabled=!excelInput.files.length;});
    importButton.addEventListener('click',async()=>{
        if(!excelInput.files.length)return;
        importButton.disabled=true;
        importButton.textContent='Leyendo Excel...';
        const payload=new FormData();payload.append('archivo',excelInput.files[0]);
        try{
            const response=await fetch(importUrl,{method:'POST',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':csrf},body:payload});
            const data=await response.json();
            if(!response.ok){const error=data.errors?Object.values(data.errors).flat()[0]:data.message;message('danger',error||'No se pudo leer el Excel.');return;}
            let added=0,duplicates=0;
            (data.items||[]).forEach(source=>{
                const item={...source};
                item.codigo=String(item.codigo||'').toUpperCase().replace(/\s+/g,'');
                item.origen=String(item.origen||fields.origen.value).toUpperCase();
                item.destino=String(item.destino||'').toUpperCase();
                item.peso=Number(item.peso).toFixed(3);
                item.cantidad=item.cantidad?Number(item.cantidad):null;
                ['direccion_de_origen','direccion_destinatario','provincia'].forEach(key=>item[key]=item[key]?String(item[key]).toUpperCase():null);
                if(!item.codigo||prelista.some(existing=>existing.codigo===item.codigo)){duplicates++;return;}
                prelista.push(item);added++;
            });
            if(added){persist();render();}
            const warnings=Array.isArray(data.warnings)?data.warnings:[];
            const details=warnings.slice(0,5).join(' ')+(warnings.length>5?' Hay '+(warnings.length-5)+' fila(s) más con observaciones.':'');
            const duplicateNote=duplicates?' Se omitieron '+duplicates+' código(s) que ya estaban en la prelista.':'';
            const summary='Se añadieron '+added+' paquete(s) desde el Excel.'+duplicateNote+(details?' '+details:'');
            message(warnings.length||duplicates?'warning':(added?'success':'info'),summary);
            excelInput.value='';
        }catch(error){message('danger','Error de conexión al cargar el Excel.');}
        finally{importButton.textContent='Cargar Excel a prelista';importButton.disabled=!excelInput.files.length;}
    });
    document.getElementById('psAdd').addEventListener('click',()=>{
        const item={}; Object.entries(fields).forEach(([key,input])=>item[key]=input.value.trim());
        item.codigo=item.codigo.toUpperCase().replace(/\s+/g,''); item.origen=item.origen.toUpperCase(); item.destino=item.destino.toUpperCase(); item.peso=Number(item.peso).toFixed(3); item.cantidad=item.cantidad?Number(item.cantidad):null;
        ['direccion_de_origen','direccion_destinatario','provincia'].forEach(key=>item[key]=item[key]?item[key].toUpperCase():null);
        if(!item.codigo||!item.origen||!item.destino||!Number(item.peso)||Number(item.peso)<=0){message('danger','Completa código, origen, destino y un peso válido.');return;}
        if(prelista.some(row=>row.codigo===item.codigo)){message('danger','Ese código ya está en la prelista.');return;}
        prelista.push(item);persist();render();message('success','Paquete añadido a la prelista.');
        ['codigo','peso','cantidad','destino','direccion_de_origen','direccion_destinatario','provincia'].forEach(key=>fields[key].value='');fields.codigo.focus();
    });
    rows.addEventListener('click',event=>{const button=event.target.closest('[data-remove]');if(!button)return;prelista.splice(Number(button.dataset.remove),1);persist();render();});
    document.getElementById('psClear').addEventListener('click',()=>{
        if(!prelista.length)return;
        if(!window.confirm('¿Quieres quitar todos los registros de la prelista?'))return;
        prelista.length=0;try{localStorage.removeItem(storageKey);}catch(error){}render();message('success','Se quitaron todos los registros de la prelista.');
    });
    save.addEventListener('click',async()=>{
        save.disabled=true;
        try{
            const response=await fetch(form.action,{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':csrf},body:JSON.stringify({items:prelista})});
            const data=await response.json();
            if(!response.ok){const error=data.errors?Object.values(data.errors).flat()[0]:data.message;message('danger',error||'No se pudo guardar la prelista.');return;}
            message('success',data.message||'Prelista guardada.');prelista.length=0;try{localStorage.removeItem(storageKey);}catch(error){}render();
        }catch(error){message('danger','Error de conexión al guardar la prelista.');}
        finally{save.disabled=!prelista.length;}
    });
    render();
})();
</script>
@endsection
