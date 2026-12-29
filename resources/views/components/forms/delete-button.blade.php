@props(['formName', 'routeName', 'id', 'name'])
<button form="{{ $formName }}-{{ $id }}" class="btn btn-outline-danger px-3" >{{$name}}</button>
                             
<form id="{{ $formName }}-{{ $id }}" action="{{ route($routeName, $id) }}" method="post" data-confirm="{{ __('messages.confirm_delete_this') }}">
    @csrf
    @method('DELETE')
</form>