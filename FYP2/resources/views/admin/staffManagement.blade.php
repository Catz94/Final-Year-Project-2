@extends('admin.layout')

@section('title', 'Staff Management')
@section('page-heading', 'Staff Management')
@section('header-tools')
    <form id="staff-page-search" class="relative hidden sm:block" role="search" autocomplete="off">
        <label for="staff-page-search-input" class="sr-only">Find a department or doctor</label>
        <input id="staff-page-search-input" type="search" class="w-56 rounded-lg border-slate-300 py-2 pl-9 pr-3 text-sm focus:border-blue-600 focus:ring-blue-600 lg:w-72" placeholder="Find department or doctor…" aria-label="Find a department or doctor" aria-controls="staff-page-search-results" aria-expanded="false">
        <span class="material-symbols-outlined pointer-events-none absolute left-2.5 top-2 text-lg text-slate-500" aria-hidden="true">search</span>
        <div id="staff-page-search-results" class="absolute right-0 top-full z-30 mt-2 hidden max-h-72 w-72 overflow-y-auto rounded-lg border border-slate-200 bg-white p-1 shadow-lg" role="listbox"></div>
    </form>
@endsection

@section('content')
    @if ($errors->any())
        <div class="mb-5 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
            <ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <section class="mb-8 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-4">
            <h2 class="text-xl font-bold">Departments</h2>
            <p class="mt-1 text-sm text-slate-600">Add, rename, or remove departments that are not in use.</p>
        </div>
        <form method="POST" action="{{ route('admin.departments.store') }}" class="mb-5 flex flex-col gap-2 sm:flex-row">
            @csrf
            <label class="sr-only" for="new-dept-name">New department name</label>
            <input id="new-dept-name" name="deptName" required maxlength="100" class="flex-1 rounded-lg border-slate-300" placeholder="New department name">
            <button class="rounded-lg bg-blue-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Add department</button>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-3">Department</th><th class="px-3 py-3">Doctors</th><th class="px-3 py-3">Queue records</th><th class="px-3 py-3 text-right">Actions</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($departments as $department)
                        <tr id="department-{{ \Illuminate\Support\Str::slug($department->deptId) }}" class="scroll-mt-24" data-staff-search data-name="{{ $department->deptName }}" data-kind="Department">
                            <td class="px-3 py-3">
                                <form id="department-{{ $loop->index }}" method="POST" action="{{ route('admin.departments.update', $department->deptId) }}" class="flex min-w-64 gap-2">
                                    @csrf @method('PUT')
                                    <input name="deptName" value="{{ $department->deptName }}" required maxlength="100" class="w-full rounded-md border-slate-300 py-1.5 text-sm">
                                </form>
                                <p class="mt-1 font-mono text-xs text-slate-400">{{ $department->deptId }}</p>
                            </td>
                            <td class="px-3 py-3">{{ $department->doctorsCount }}</td>
                            <td class="px-3 py-3">{{ $department->queueCount }}</td>
                            <td class="px-3 py-3 text-right">
                                <div class="flex justify-end gap-2">
                                    <button form="department-{{ $loop->index }}" class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50">Save</button>
                                    <form method="POST" action="{{ route('admin.departments.delete', $department->deptId) }}" onsubmit="return confirm('Remove this department?')">
                                        @csrf @method('DELETE')
                                        <button class="rounded-md border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-700 disabled:cursor-not-allowed disabled:opacity-40" @disabled($department->doctorsCount > 0 || $department->queueCount > 0) title="Departments with doctors or queue history cannot be removed.">Remove</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-8 text-center text-slate-500">No departments found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-xs text-slate-500">Departments with assigned doctors or queue history are protected from deletion so historical records remain intact.</p>
    </section>

    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="mb-4">
            <h2 class="text-xl font-bold">Doctor assignments</h2>
            <p class="mt-1 text-sm text-slate-600">Change each doctor's department and availability.</p>
        </div>
        @if ($doctorSearch !== '')
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-blue-50 px-4 py-3 text-sm text-blue-900">
                <span>Showing doctor matches for <strong>{{ $doctorSearch }}</strong>.</span>
                <a href="{{ route('admin.staff') }}" class="font-semibold underline">Show all doctors</a>
            </div>
        @endif
        <form method="POST" action="{{ route('admin.staff.doctors.store') }}" class="mb-6 rounded-lg border border-slate-200 bg-slate-50 p-4 sm:p-5">
            @csrf
            <h3 class="mb-1 text-base font-bold">Add a doctor</h3>
            <p class="mb-4 text-sm text-slate-600">Create a staff login and assign the doctor to a department. The Doctor ID is generated automatically.</p>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <div>
                    <label for="new-doctor-name" class="mb-1 block text-sm font-semibold">Full name</label>
                    <input id="new-doctor-name" name="fullName" value="{{ old('fullName') }}" required maxlength="100" class="w-full rounded-lg border-slate-300 text-sm">
                </div>
                <div>
                    <label for="new-doctor-specialization" class="mb-1 block text-sm font-semibold">Specialization</label>
                    <input id="new-doctor-specialization" name="specialization" value="{{ old('specialization') }}" required maxlength="100" class="w-full rounded-lg border-slate-300 text-sm" placeholder="e.g. General outpatient">
                </div>
                <div>
                    <label for="new-doctor-email" class="mb-1 block text-sm font-semibold">Email</label>
                    <input id="new-doctor-email" name="email" type="email" value="{{ old('email') }}" required maxlength="100" autocomplete="email" class="w-full rounded-lg border-slate-300 text-sm" placeholder="doctor@hospital.com">
                </div>
                <div>
                    <label for="new-doctor-department" class="mb-1 block text-sm font-semibold">Department</label>
                    <select id="new-doctor-department" name="deptId" required class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">Select a department</option>
                        @foreach ($departmentOptions as $department)
                            <option value="{{ $department->deptId }}" @selected(old('deptId') === $department->deptId)>{{ $department->deptName }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="new-doctor-password" class="mb-1 block text-sm font-semibold">Initial password</label>
                    <input id="new-doctor-password" name="doctorPassword" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="w-full rounded-lg border-slate-300 text-sm" placeholder="At least 8 characters">
                </div>
            </div>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <label class="inline-flex items-center gap-2 text-sm font-medium">
                    <input type="hidden" name="isAvailable" value="0">
                    <input type="checkbox" name="isAvailable" value="1" @checked(old('isAvailable', '1') === '1') class="rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                    Available for queue assignment
                </label>
                <button type="submit" class="rounded-lg bg-blue-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Create doctor</button>
            </div>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-[980px] w-full table-fixed divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="w-[14%] px-3 py-3">Doctor</th><th class="w-[16%] px-3 py-3">Specialization</th><th class="w-[21%] px-3 py-3">Email</th><th class="w-[30%] px-3 py-3">Department</th><th class="w-[12%] px-3 py-3">Availability</th><th class="w-[7%] px-3 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($doctors as $doctor)
                        <tr id="doctor-{{ \Illuminate\Support\Str::slug($doctor->doctorId) }}" class="scroll-mt-24" data-staff-search data-name="{{ $doctor->fullName }}" data-kind="Doctor">
                            <td class="whitespace-nowrap px-3 py-4"><p class="font-semibold">{{ $doctor->fullName }}</p><p class="font-mono text-xs text-slate-500">{{ $doctor->doctorId }}</p></td>
                            <td class="px-3 py-4">{{ trim($doctor->specialization) }}</td>
                            <td class="px-3 py-4">
                                <form id="doctor-assignment-{{ $loop->index }}" method="POST" action="{{ route('admin.staff.doctors.update', $doctor->doctorId) }}">
                                    @csrf @method('PUT')
                                </form>
                                <label class="sr-only" for="doctor-email-{{ $loop->index }}">Email for {{ $doctor->fullName }}</label>
                                <input id="doctor-email-{{ $loop->index }}" type="email" name="email" value="{{ $doctor->email }}" maxlength="100" autocomplete="email" form="doctor-assignment-{{ $loop->index }}" class="w-full rounded-md border-slate-300 py-2 text-sm" placeholder="Not added">
                            </td>
                            <td class="px-3 py-4">
                                <label class="sr-only" for="dept-{{ $loop->index }}">Department for {{ $doctor->fullName }}</label>
                                <select id="dept-{{ $loop->index }}" name="deptId" form="doctor-assignment-{{ $loop->index }}" required class="w-full rounded-md border-slate-300 py-2 text-sm">
                                    @foreach ($departmentOptions as $department)
                                        <option value="{{ $department->deptId }}" @selected($doctor->deptId === $department->deptId)>{{ $department->deptName }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4">
                                <input type="hidden" name="isAvailable" value="0" form="doctor-assignment-{{ $loop->index }}">
                                <label class="inline-flex items-center gap-2 text-sm">
                                    <input type="checkbox" name="isAvailable" value="1" form="doctor-assignment-{{ $loop->index }}" @checked($doctor->isAvailable) class="rounded border-slate-300 text-blue-700 focus:ring-blue-600">
                                    Available
                                </label>
                            </td>
                            <td class="px-3 py-4 text-right">
                                <button type="submit" form="doctor-assignment-{{ $loop->index }}" class="rounded-md bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800">Save</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-8 text-center text-slate-500">No doctors found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.getElementById('staff-page-search');
            const input = document.getElementById('staff-page-search-input');
            const results = document.getElementById('staff-page-search-results');
            const entries = [...document.querySelectorAll('[data-staff-search]')];

            if (!form || !input || !results) return;

            const hideResults = () => {
                results.classList.add('hidden');
                input.setAttribute('aria-expanded', 'false');
            };

            const goToEntry = (entry) => {
                if (!entry) return;
                hideResults();
                entry.scrollIntoView({ behavior: 'smooth', block: 'center' });
                entry.classList.add('bg-blue-50', 'ring-2', 'ring-inset', 'ring-blue-400');
                window.setTimeout(() => entry.classList.remove('bg-blue-50', 'ring-2', 'ring-inset', 'ring-blue-400'), 1800);
            };

            const renderResults = () => {
                const query = input.value.trim().toLocaleLowerCase();
                results.replaceChildren();
                if (!query) return hideResults();

                const matches = entries.filter((entry) => entry.dataset.name.toLocaleLowerCase().includes(query));
                matches.slice(0, 8).forEach((entry) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.setAttribute('role', 'option');
                    button.className = 'flex w-full items-center justify-between gap-3 rounded-md px-3 py-2 text-left text-sm hover:bg-blue-50';
                    const name = document.createElement('span');
                    name.className = 'font-medium text-slate-800';
                    name.textContent = entry.dataset.name;
                    const kind = document.createElement('span');
                    kind.className = 'text-xs text-slate-500';
                    kind.textContent = entry.dataset.kind;
                    button.append(name, kind);
                    button.addEventListener('click', () => goToEntry(entry));
                    results.append(button);
                });

                if (!matches.length) {
                    const empty = document.createElement('p');
                    empty.className = 'px-3 py-2 text-sm text-slate-500';
                    empty.textContent = 'No matching department or doctor.';
                    results.append(empty);
                }
                results.classList.remove('hidden');
                input.setAttribute('aria-expanded', 'true');
            };

            input.addEventListener('input', renderResults);
            form.addEventListener('submit', (event) => {
                event.preventDefault();
                const query = input.value.trim().toLocaleLowerCase();
                const match = entries.find((entry) => entry.dataset.name.toLocaleLowerCase() === query)
                    || entries.find((entry) => entry.dataset.name.toLocaleLowerCase().includes(query));
                goToEntry(match);
            });
            document.addEventListener('click', (event) => {
                if (!form.contains(event.target)) hideResults();
            });
            input.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') hideResults();
            });
        });
    </script>
@endsection
