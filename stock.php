<?php require_once 'php_action/db_connect.php'; ?>
<?php require_once 'includes/header.php'; ?>

<div class="row">
	<div class="col-md-12">

		<ol class="breadcrumb">
		  <li><a href="dashboard.php">Home</a></li>
		  <li class="active">Stock</li>
		</ol>

		<div class="panel panel-default">
			<div class="panel-heading">
				<div class="page-heading"><i class="glyphicon glyphicon-transfer"></i> Manage Stock (Stock In / Stock Out)</div>
			</div> <!-- /panel-heading -->
			<div class="panel-body">

				<div id="stock-page-messages"></div>

				<div class="table-responsive">
					<table class="table table-bordered table-striped" id="manageStockTable" style="width:100%;">
						<thead>
							<tr>
								<th style="width:10%;">Photo</th>
								<th>Product Name</th>
								<th>Price</th>
								<th>Quantity</th>
								<th>Brand</th>
								<th style="width:20%;">Options</th>
							</tr>
						</thead>
					</table>
				</div> <!-- /table-responsive -->

			</div> <!-- /panel-body -->
		</div> <!-- /panel -->
	</div> <!-- /col-md-12 -->
</div> <!-- /row -->


<!-- Stock In / Stock Out Modal -->
<div class="modal fade" id="stockMovementModal" tabindex="-1" role="dialog">
  <div class="modal-dialog">
    <div class="modal-content">
      <form class="form-horizontal" id="stockMovementForm" action="php_action/recordStockMovement.php" method="POST">
        <div class="modal-header">
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
          <h4 class="modal-title" id="stockModalTitle"><i class="glyphicon glyphicon-transfer"></i> Stock Movement</h4>
        </div>

        <div class="modal-body">
          <div id="stock-modal-messages"></div>

          <input type="hidden" id="stockProductId" name="product_id" value="">
          <input type="hidden" id="stockMovementType" name="movement_type" value="IN">

          <div class="form-group">
            <label class="col-sm-4 control-label">Product</label>
            <div class="col-sm-8">
              <p class="form-control-static"><strong id="stockProductName"></strong></p>
            </div>
          </div>

          <div class="form-group">
            <label class="col-sm-4 control-label">Current Stock</label>
            <div class="col-sm-8">
              <p class="form-control-static"><span class="label label-default" id="stockPreviousQty">0</span></p>
            </div>
          </div>

          <div class="form-group" id="supplierGroup">
            <label for="stockSupplierId" class="col-sm-4 control-label">Supplier</label>
            <div class="col-sm-8">
              <select class="form-control" id="stockSupplierId" name="supplier_id">
                <option value="">~~SELECT SUPPLIER~~</option>
                <?php
                $supSql = "SELECT supplier_id, supplier_name FROM suppliers WHERE status = 1 ORDER BY supplier_name ASC";
                $supRes = $connect->query($supSql);
                if ($supRes) {
                  while ($sup = $supRes->fetch_assoc()) {
                    echo "<option value='" . (int)$sup['supplier_id'] . "'>" . htmlspecialchars($sup['supplier_name'], ENT_QUOTES, 'UTF-8') . "</option>";
                  }
                }
                ?>
              </select>
            </div>
          </div>

          <div class="form-group">
            <label for="stockQuantity" class="col-sm-4 control-label">Quantity <span class="text-danger">*</span></label>
            <div class="col-sm-8">
              <input type="number" min="1" class="form-control" id="stockQuantity" name="quantity" placeholder="Enter quantity" required autocomplete="off">
            </div>
          </div>

          <div class="form-group">
            <label for="stockReferenceNo" class="col-sm-4 control-label">Reference #</label>
            <div class="col-sm-8">
              <input type="text" class="form-control" id="stockReferenceNo" name="reference_no" placeholder="Invoice / PO / Receipt #" autocomplete="off">
            </div>
          </div>

          <div class="form-group">
            <label for="stockRemarks" class="col-sm-4 control-label">Remarks</label>
            <div class="col-sm-8">
              <textarea class="form-control" id="stockRemarks" name="remarks" rows="2" placeholder="Optional notes or reason"></textarea>
            </div>
          </div>
        </div> <!-- /modal-body -->

        <div class="modal-footer">
          <button type="button" class="btn btn-default" data-dismiss="modal"><i class="glyphicon glyphicon-remove-sign"></i> Close</button>
          <button type="submit" class="btn btn-primary" id="saveStockMovementBtn" data-loading-text="Saving..."><i class="glyphicon glyphicon-ok-sign"></i> Save Stock</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
var manageStockTable;

$(document).ready(function() {
  manageStockTable = $('#manageStockTable').DataTable({
    'ajax': 'php_action/fetchStock.php',
    'order': []
  });

  $('#stockMovementForm').on('submit', function(e) {
    e.preventDefault();
    var form = $(this);
    var btn = $('#saveStockMovementBtn');

    btn.button('loading');
    $('#stock-modal-messages').html('');

    $.ajax({
      url: form.attr('action'),
      type: form.attr('method'),
      data: form.serialize(),
      dataType: 'json',
      success: function(response) {
        btn.button('reset');
        if (response.success) {
          $('#stockMovementModal').modal('hide');
          manageStockTable.ajax.reload(null, false);
          $('#stock-page-messages').html(
            '<div class="alert alert-success alert-dismissible">' +
            '<button type="button" class="close" data-dismiss="alert">&times;</button>' +
            '<strong>Success!</strong> ' + response.messages +
            '</div>'
          );
        } else {
          $('#stock-modal-messages').html(
            '<div class="alert alert-danger">' +
            '<strong>Error:</strong> ' + response.messages +
            '</div>'
          );
        }
      },
      error: function() {
        btn.button('reset');
        $('#stock-modal-messages').html(
          '<div class="alert alert-danger">Server error while saving stock movement.</div>'
        );
      }
    });
  });
});

function openStockModal(productId, movementType, productName, currentStock) {
  $('#stockMovementForm')[0].reset();
  $('#stock-modal-messages').html('');
  $('#stockProductId').val(productId);
  $('#stockMovementType').val(movementType);
  $('#stockProductName').text(productName);
  $('#stockPreviousQty').text(currentStock);

  if (movementType === 'IN') {
    $('#stockModalTitle').html('<i class="glyphicon glyphicon-plus text-success"></i> Stock In — ' + productName);
    $('#supplierGroup').show();
    $('#saveStockMovementBtn').removeClass('btn-warning').addClass('btn-success').html('<i class="glyphicon glyphicon-ok-sign"></i> Save Stock In');
  } else {
    $('#stockModalTitle').html('<i class="glyphicon glyphicon-minus text-warning"></i> Stock Out — ' + productName);
    $('#supplierGroup').hide();
    $('#stockSupplierId').val('');
    $('#saveStockMovementBtn').removeClass('btn-success').addClass('btn-warning').html('<i class="glyphicon glyphicon-ok-sign"></i> Save Stock Out');
  }
}
</script>

<?php require_once 'includes/footer.php'; ?>