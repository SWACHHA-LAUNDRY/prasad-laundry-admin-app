@extends('admin.layout')
@section('title','Menu Manage')
@section('content')
<div class="page-head"><div><h1>Process Menu Manage</h1><p class="page-sub">Manage Process Menu Manage for Swachha Laundry</p></div></div>
<div class="card">
<form id="menuForm" class="grid">
<input name="menu_name" placeholder="Menu name" required>
<input name="menu_controller" placeholder="Route key e.g. admin.orders">
<input name="menu_icon" placeholder="Icon">
<input name="menu_level" type="number" min="0" max="3" value="0">
<input name="menu_mapped_under" type="number" value="0" placeholder="Parent id">
<label><input type="checkbox" name="is_dropdown" value="1"> Is dropdown</label>
<button class="btn" type="submit">Save Menu</button>
</form>
</div>
<div class="card">
<div class="table-wrap">
<table id="menuTable">
<thead><tr><th>ID</th><th>Level</th><th>Name</th><th>Controller</th><th>Parent</th><th></th></tr></thead>
<tbody>
<tr class="menu-sk"><td colspan="6">
  <div class="sk-row"><div class="sk" style="height:14px"></div><div class="sk sk-line"></div><div class="sk" style="height:14px"></div><div class="sk" style="height:14px"></div></div>
  <div class="sk-row"><div class="sk" style="height:14px"></div><div class="sk sk-line"></div><div class="sk" style="height:14px"></div><div class="sk" style="height:14px"></div></div>
  <div class="sk-row"><div class="sk" style="height:14px"></div><div class="sk sk-line"></div><div class="sk" style="height:14px"></div><div class="sk" style="height:14px"></div></div>
</td></tr>
</tbody>
</table>
</div>
</div>
@endsection
@push('scripts')
<script>
async function loadMenus() {
  const tbody = document.querySelector('#menuTable tbody');
  tbody.innerHTML = `<tr class="menu-sk"><td colspan="6">
    <div class="sk-row"><div class="sk" style="height:14px"></div><div class="sk sk-line"></div><div class="sk" style="height:14px"></div><div class="sk" style="height:14px"></div></div>
    <div class="sk-row"><div class="sk" style="height:14px"></div><div class="sk sk-line"></div><div class="sk" style="height:14px"></div><div class="sk" style="height:14px"></div></div>
  </td></tr>`;
  const res = await fetch(@json(route('admin.menus.list')), { headers: { 'Accept': 'application/json' }});
  const data = await res.json();
  tbody.innerHTML = '';
  (data.menuList || []).forEach(m => {
    const tr = document.createElement('tr');
    tr.innerHTML = `<td>${m.id}</td><td>${m.menu_level}</td><td>${'&nbsp;'.repeat(m.menu_level*4)}${m.menu_name}</td><td>${m.menu_controller||''}</td><td>${m.menu_mapped_under}</td>
      <td><button class="btn btn-outline" data-id="${m.id}">Delete</button></td>`;
    tbody.appendChild(tr);
  });
  tbody.querySelectorAll('button[data-id]').forEach(btn => {
    btn.onclick = async () => {
      await fetch(`/admin/menus/${btn.dataset.id}`, {
        method: 'DELETE',
        headers: { 'X-CSRF-TOKEN': window.SWACHHA.csrf, 'Accept': 'application/json' }
      });
      loadMenus();
    };
  });
}
document.getElementById('menuForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const fd = new FormData(e.target);
  const body = Object.fromEntries(fd.entries());
  body.is_dropdown = fd.get('is_dropdown') ? 1 : 0;
  await fetch(@json(route('admin.menus.store')), {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': window.SWACHHA.csrf,
      'Accept': 'application/json'
    },
    body: JSON.stringify(body)
  });
  e.target.reset();
  loadMenus();
});
loadMenus();
</script>
@endpush
