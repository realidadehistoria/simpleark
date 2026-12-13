(function($){
  'use strict';
  function form(){return $('#simpleArkSettingsForm');}
  function refresh(){
    var selector=$('#arkAssignmentMode');
    var mode=selector.val(), show=mode==='api';
    $('#simpleArkApiConnectFields').prop('hidden',!show);
    var status=$('#simpleArkApiConnectionState');
    status.text(status.attr(status.attr('data-connected')==='1'&&show?'data-connected-label':'data-inactive-label')||'');
  }
  function responseMessage(data){
    if(!data) return '';
    if(data.content&&typeof data.content==='object')return data.content.message||'';
    return typeof data.content==='string'?data.content:'';
  }
  $(document).off('change.saApi','#arkAssignmentMode').on('change.saApi','#arkAssignmentMode',refresh);
  $(document).off('click.saApi','#simpleArkApiConnectButton').on('click.saApi','#simpleArkApiConnectButton',function(){
    var button=$(this),status=$('#simpleArkApiConnectionState'),token=$('#arkApiToken').val();
    var endpoint=($('#arkApiUrl').val()||'').trim();
    if(!/^https:\/\/[^/?#\s]+(?:\/[^?#\s]*)?\/api\/index\.php$/.test(endpoint)){
      status.text(status.attr('data-invalid-url-label'));return;
    }
    if(!token){status.text(status.attr('data-failed-label'));return;}
    button.prop('disabled',true);
    $.ajax({url:button.attr('data-url'),type:'POST',dataType:'json',data:{csrfToken:form().find('input[name="csrfToken"]').val(),arkApiUrl:$('#arkApiUrl').val(),arkApiToken:token}})
     .done(function(data){var ok=data&&(data.status===true||data.status===1||data.status==='1');
       if(ok){status.attr('data-connected','1');$('#arkApiToken').val('');refresh();}
       status.text(responseMessage(data)||status.attr(ok?'data-connected-label':'data-failed-label'));
     }).fail(function(){status.text(status.attr('data-failed-label'));})
     .always(function(){button.prop('disabled',false);});
  });
  $(document).off('click.saJats','#simpleArkJatsTokenButton,#simpleArkJatsRevokeButton').on('click.saJats','#simpleArkJatsTokenButton,#simpleArkJatsRevokeButton',function(){
    var button=$(this),status=$('#simpleArkJatsTokenResult'),buttons=$('#simpleArkJatsTokenButton,#simpleArkJatsRevokeButton');buttons.prop('disabled',true);
    $.ajax({url:button.attr('data-url'),type:'POST',dataType:'json',data:$('#simpleArkJatsTokenForm').serialize()})
      .done(function(data){
        var ok=data&&(data.status===true||data.status===1||data.status==='1');
        if(ok){var state=$('#simpleArkJatsTokenState');state.text(state.attr(button.is('#simpleArkJatsRevokeButton')?'data-inactive-label':'data-active-label')||'');}
        if(ok&&data.content&&data.content.token){
          status.empty().append($('<p>').text(data.content.message||''));
          $('<input>',{type:'text',readonly:true,style:'width:100%;max-width:48em;font-family:monospace'}).val(data.content.token).on('focus click',function(){this.select();}).appendTo(status);
        }else status.text(responseMessage(data));
      }).fail(function(){status.text('Error');}).always(function(){buttons.prop('disabled',false);});
  });
  $(document).ready(refresh);
  $(document).ajaxComplete(function(){if($('#simpleArkSettingsForm').length)refresh();});
})(jQuery);
