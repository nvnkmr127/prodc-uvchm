<div class="tab-pane fade" id="documents" role="tabpanel" aria-labelledby="documents-tab">
    @if(($studentDocuments ?? collect())->isEmpty())
        <p class="text-muted mb-0">No documents uploaded by this student yet.</p>
    @else
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0">
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Size</th>
                        <th>Status</th>
                        <th>Remarks</th>
                        <th>Reviewed By</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($studentDocuments as $doc)
                        <tr>
                            <td class="text-uppercase font-weight-bold">{{ $doc->type }}</td>
                            <td>{{ number_format($doc->size / 1024, 1) }} KB</td>
                            <td>
                                <span class="badge badge-{{ $doc->status === 'approved' ? 'success' : ($doc->status === 'rejected' ? 'danger' : 'warning') }}">
                                    {{ ucfirst($doc->status) }}
                                </span>
                            </td>
                            <td>{{ $doc->remarks ?? '—' }}</td>
                            <td>{{ $doc->reviewer?->name ?? '—' }}</td>
                            <td>
                                @can('manage students')
                                    <form action="{{ route('admin.students.documents.review', [$student, $doc]) }}" method="POST" class="form-inline">
                                        @csrf
                                        <input type="text" name="remarks" class="form-control form-control-sm mr-1" placeholder="Remarks (required to reject)">
                                        <button type="submit" name="status" value="approved" class="btn btn-sm btn-success mr-1">Verify</button>
                                        <button type="submit" name="status" value="rejected" class="btn btn-sm btn-danger">Reject</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
