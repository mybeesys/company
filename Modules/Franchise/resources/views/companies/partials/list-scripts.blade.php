<script>
    let currentView = 'all';
    let companiesTable = null;

    function initCompaniesTable() {
        if (companiesTable || !document.getElementById('companies_table')) {
            return;
        }

        companiesTable = window.companiesTable = $('#companies_table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: "{{ route('franchise.companies.index') }}",
                data: function (d) {
                    d.view_type = currentView;
                }
            },
            columns: [
                { data: 'name_ar' },
                { data: 'city' },
                { data: 'vat_no' },
                { data: 'status_label' },
                { data: 'mobile' },
                { data: 'actions', orderable: false, searchable: false }
            ],
            drawCallback: function () {
                KTMenu.createInstances();
            }
        });

        $('.filter-tab').on('click', function (e) {
            e.preventDefault();
            $('.filter-tab').removeClass('active');
            $(this).addClass('active');
            currentView = $(this).data('view');
            companiesTable.draw();
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (document.getElementById('companies_table')) {
            initCompaniesTable();
        }
    });

    function deleteCompany(id, name) {
        Swal.fire({
            text: "{{ __('franchise::lang.delete_confirm') }}" + (name ? ' (' + name + ')' : ''),
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: "{{ __('franchise::lang.delete') }}",
            cancelButtonText: "{{ __('franchise::lang.cancel') }}",
            customClass: {
                confirmButton: 'btn btn-danger',
                cancelButton: 'btn btn-light'
            }
        }).then(function (result) {
            if (!result.isConfirmed) return;
            $.ajax({
                url: `/franchise/companies/${id}`,
                method: 'POST',
                data: { _method: 'DELETE', _token: '{{ csrf_token() }}' },
                success: function (res) {
                    if (companiesTable) companiesTable.draw(false);
                    Swal.fire({
                        text: res.message || "{{ __('franchise::lang.deleted_successfully') }}",
                        icon: 'success',
                        confirmButtonText: "{{ __('franchise::lang.ok') }}",
                        customClass: { confirmButton: 'btn btn-primary' }
                    });
                },
                error: function (err) {
                    let errorMessage = "{{ __('franchise::lang.error') }}";
                    if (err.responseJSON && err.responseJSON.message) {
                        errorMessage = err.responseJSON.message;
                    }
                    Swal.fire({
                        text: errorMessage,
                        icon: 'error',
                        confirmButtonText: "{{ __('franchise::lang.ok') }}",
                        customClass: { confirmButton: 'btn btn-primary' }
                    });
                }
            });
        });
    }
</script>
