@extends('backend.layouts.app')

@section('content')
	<div class="row">
		<div class="col-lg-8 col-xxl-6 mx-auto">
            @can('system_update')
                <div class="card">
                    <div class="card-header">
                        <h3 class="h6 mb-0">{{ translate('System Version') }}</h3>
                    </div>
                    <div class="card-body">
                        @if(session('system_version_updated'))
                            <div class="alert alert-success" role="status">{{ translate('System version updated successfully.') }}</div>
                        @endif
                        <form action="{{ route('system.version.update') }}" method="POST">
                            @csrf
                            <div class="form-group">
                                <label for="current_version">{{ translate('Current system version') }}</label>
                                <input type="text" id="current_version" name="current_version"
                                    class="form-control @error('current_version') is-invalid @enderror"
                                    value="{{ old('current_version', get_setting('current_version')) }}"
                                    placeholder="10.0.0" pattern="[0-9]+\.[0-9]+\.[0-9]+" maxlength="32" required
                                    aria-describedby="current-version-help">
                                <small id="current-version-help" class="form-text text-muted">{{ translate('Enter the installed release version, for example 10.0.0.') }}</small>
                                @error('current_version')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <button type="submit" class="btn btn-primary">{{ translate('Save Version') }}</button>
                        </form>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        <h3 class="h6 mb-0">{{ translate('Mobile Minimum Versions') }}</h3>
                    </div>
                    <div class="card-body">
                        @if(session('mobile_versions_updated'))
                            <div class="alert alert-success" role="status">{{ translate('Mobile minimum versions updated successfully.') }}</div>
                        @endif
                        <p class="text-muted">{{ translate('Set the minimum supported version for each mobile app, for example 1.0.0.') }}</p>
                        <form action="{{ route('system.mobile-versions.update') }}" method="POST">
                            @csrf
                            @foreach(\App\Support\MobileVersions::FIELDS as $field => [$app, $platform, $label])
                                <div class="form-group">
                                    <label for="{{ $field }}">{{ translate($label) }}</label>
                                    <input type="text" id="{{ $field }}" name="{{ $field }}"
                                        class="form-control @error($field) is-invalid @enderror"
                                        value="{{ old($field, \App\Support\MobileVersions::minimum($app, $platform)) }}"
                                        placeholder="1.0.0" pattern="[0-9]+\.[0-9]+\.[0-9]+" maxlength="32" required>
                                    @error($field)
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            @endforeach
                            <button type="submit" class="btn btn-primary">{{ translate('Save Mobile Versions') }}</button>
                        </form>
                    </div>
                </div>
            @endcan


		</div>
	</div>
@endsection
