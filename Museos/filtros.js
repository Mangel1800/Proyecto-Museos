// Declaraciones iniciales
//array para select múltiple
const filtros = {
  inicio: null,
  fin: null,
  nacionalidad: [],
  residencia: null,
  motivo: null,
  lengua: [],
  frecuencia: null,
  estudios: null
};
const selects = ['residencia', 'motivo', 'frecuencia', 'estudios']; 

function updateListado(){
  // Actualiza los labels 
  for(const [k,v] of Object.entries(filtros)){
    const lbl = $('#lbl_'+k);
    lbl.empty();

    // si el filtro es arreglo -> chips con 'x'
    if(Array.isArray(v)){
      if(v.length > 0){
        v.forEach((item, idx)=>{
          const chip = $('<span class="chip-inline"></span>').text(item);
          const x = $('<span class="x">×</span>').on('click',()=>{
            filtros[k].splice(idx,1);
            updateListado(); load();
          });
          chip.append(x);
          lbl.append(chip);
        });
      } else {
        lbl.text('—');
      }
      continue;
    }

    // valor simple
    if(v){
      const chip = $('<span class="chip-inline"></span>').text(v);
      const x = $('<span class="x">×</span>').on('click',()=>{
        filtros[k]=null; applyStateToUI(); load();
      });
      chip.append(x);
      lbl.append(chip);
    }else{
      lbl.text('—');
    }
  }
}

function applyStateToUI(){
  $('#f_inicio').val(filtros.inicio||'');
  $('#f_fin').val(filtros.fin||'');
  for(const s of selects){ $('#'+s).val(filtros[s]||''); }
  updateListado();
}

function bindInputs(){
  $('#f_inicio').on('change',e=>{filtros.inicio=e.target.value;updateListado();});
  $('#f_fin').on('change',e=>{filtros.fin=e.target.value;updateListado();});

  $('.reset-date').on('click',function(){
    const target=$(this).data('target');
    $('#'+target).val('');
    filtros[target==='f_inicio'?'inicio':'fin']=null;
    updateListado(); load();
  });

  for(const s of selects){
    $('#'+s).on('change',e=>{
      filtros[s]=e.target.value||null;
      updateListado();
    });
  }

  $('#lengua').on('change',e=>{
    const val=e.target.value;
    if(val && !filtros.lengua.includes(val)){
      filtros.lengua.push(val);
      $('#lengua').val('');
    }
    updateListado();
  });

  $('#nacionalidad').on('change',e=>{
    const val=e.target.value;
    if(val && !filtros.nacionalidad.includes(val)){
      filtros.nacionalidad.push(val);
      $('#nacionalidad').val('');
    }
    updateListado();
  });

  $('#btn_limpiar').on('click',()=>{
    for(const k in filtros){
      filtros[k]= (k==='lengua' || k==='nacionalidad') ? [] : null;
    }
    applyStateToUI(); load();
  });

  $('#btn_buscar').on('click',()=> load());

  $('.tab').on('click',function(){
    // habilitar ambas pestañas
    $('.tab').removeClass('active');
    $(this).addClass('active');
    $('.tabcontent').removeClass('active');
    $('#tab_'+$(this).data('tab')).addClass('active');
  });
}

function fillSelect(id,items){
  const sel=$('#'+id).empty();
  sel.append(`<option value="">Añadir ${sel.prev('label').text().replace(':','')}</option>`);
  items.forEach(v=> sel.append(`<option value="${v}">${v}</option>`));
}

function loadOptions(){
  const calls=[
    $.post('loadData.php',JSON.stringify({mode:'options',field:'nacionalidad'})),
    $.post('loadData.php',JSON.stringify({mode:'options',field:'residencia'})),
    $.post('loadData.php',JSON.stringify({mode:'options',field:'motivo'})),
    $.post('loadData.php',JSON.stringify({mode:'options',field:'lengua'})),
    $.post('loadData.php',JSON.stringify({mode:'options',field:'frecuencia'})),
    $.post('loadData.php',JSON.stringify({mode:'options',field:'estudios'}))
  ];
  Promise.all(calls).then(([nac,res,mot,len,fre,est])=>{
    fillSelect('nacionalidad',nac.items);
    fillSelect('residencia',res.items);
    fillSelect('motivo',mot.items);
    fillSelect('lengua',len.items);
    fillSelect('frecuencia',fre.items);
    fillSelect('estudios',est.items);
  });
}

function renderRibbon(d){
  $('#totales').text(d.totales);
  $('#nacionales').text(d.nacionales);
  $('#extranjeros').text(d.extranjeros);
  $('#lengua_top').text(d.lengua_top);
  $('#motivo_top').text(d.motivo_top);
}

function renderTabla(rows){
  const tb=$('#tabla tbody').empty();
  rows.forEach(r=>{
    tb.append(`<tr>
      <td>${r.sexo}</td><td>${r.edad}</td><td>${r.residencia}</td><td>${r.nacionalidad}</td>
      <td>${r.escolaridad}</td><td>${r.estado_escolar}</td><td>${r.primera_leng}</td><td>${r.segunda_leng}</td>
      <td>${r.frecuencia_visita}</td><td>${r.motivo}</td><td>${r.medio_transporte}</td><td>${r.tiempo_traslado}</td>
      <td>${r.tipo_grupo}</td><td>${r.tamano_grupo}</td><td>${r.menores_grupo}</td>
    </tr>`);
  });
}

function renderTablaPais(rows){
  const tb = $('#tabla_pais tbody').empty();
  rows.forEach(r=>{
    tb.append(`<tr>
      <td>${r.pais}</td>
      <td>${r.residentes}</td>
      <td>${r.visitantes}</td>
      <td>${r.primer_lengua}</td>
      <td>${r.segunda_lengua}</td>
    </tr>`);
  });
}

function load(){
  const body={mode:'search',filtros};
  $.post('loadData.php',JSON.stringify(body),(resp)=>{
    renderRibbon(resp.resumen);
    renderTabla(resp.visitas||[]);
    renderTablaPais(resp.pais||[]);
  },'json');
}

$(function(){
  bindInputs();
  loadOptions();
  applyStateToUI();
  load();
});
