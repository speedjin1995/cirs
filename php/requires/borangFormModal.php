<div class="modal fade" id="borangFormModal" tabindex="-1" role="dialog" aria-labelledby="borangFormTitle">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content" style="border-radius: 1rem;">
      <div class="modal-body p-4">
        <h4 class="font-weight-bold mb-1" id="borangFormTitle">Print Borang</h4>
        <p class="text-muted mb-4">Select the form for DE Metrology</p>

        <button type="button" class="btn btn-outline-secondary btn-block text-left d-flex p-3 mb-3 borang-form-option" data-form="DMSB" style="border-radius: .75rem;">
          <i class="fas fa-file-alt fa-lg mt-1 mr-3" aria-hidden="true"></i>
          <span><strong>DE Metrology Form</strong><br>Download the borang with the DMSB logo</span>
        </button>
        <button type="button" class="btn btn-outline-secondary btn-block text-left d-flex p-3 mb-4 borang-form-option" data-form="TRIBUMI" style="border-radius: .75rem;">
          <i class="fas fa-file-alt fa-lg mt-1 mr-3" aria-hidden="true"></i>
          <span><strong>Tribumi Form</strong><br>Download the borang with the Tribumi logo</span>
        </button>

        <button type="button" class="btn btn-default btn-block" data-dismiss="modal">Cancel</button>
      </div>
    </div>
  </div>
</div>

<script>
// Opens the borang, first asking which form to use when any validator is DE METROLOGY
function openBorang(url, validators) {
  var isDeMetrology = validators.some(function (name) {
    return String(name).toUpperCase() === 'DE METROLOGY';
  });

  if (!isDeMetrology) {
    window.open(url, '_blank');
    return;
  }

  $('#borangFormModal .borang-form-option').off('click').on('click', function () {
    window.open(url + '&formType=' + $(this).data('form'), '_blank');
    $('#borangFormModal').modal('hide');
  });
  $('#borangFormModal').modal('show');
}
</script>
