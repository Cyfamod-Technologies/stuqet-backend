<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Http\Resources\V2\UploadedFileCollection;
use Illuminate\Http\Request;
use App\Models\Upload;
use Response;
use Auth;
use Storage;
use Image;

class SellerFileUploadController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->user()->user_type == 'seller') {
            $all_uploads = Upload::where('user_id', auth()->user()->id);

            if ($request->search != null) {
                $all_uploads->where('file_original_name', 'like', '%' . $request->search . '%');
            }
            if ($request->type != null) {
                $all_uploads->where('type', $request->type);
            }

            switch ($request->sort) {
                case 'newest':
                    $all_uploads->orderBy('created_at', 'desc');
                    break;
                case 'oldest':
                    $all_uploads->orderBy('created_at', 'asc');
                    break;
                case 'smallest':
                    $all_uploads->orderBy('file_size', 'asc');
                    break;
                case 'largest':
                    $all_uploads->orderBy('file_size', 'desc');
                    break;
                default:
                    $all_uploads->orderBy('created_at', 'desc');
                    break;
            }


            $all_uploads = $all_uploads->paginate(30)->appends(request()->query());

            return new UploadedFileCollection($all_uploads);
        }

        return response()->json([
            "result" => false,
            "data" => []
        ]);
    }

    public function upload(Request $request)
    {
        abort_unless($request->user()?->user_type === 'seller', 403);
        $request->validate(['aiz_file' => 'required|file|max:10240']);
        $file = $request->file('aiz_file');
        $extension = strtolower($file->getClientOriginalExtension());
        $types = [
            'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'svg' => 'image', 'webp' => 'image', 'gif' => 'image',
            'mp4' => 'video', 'mpg' => 'video', 'mpeg' => 'video', 'webm' => 'video', 'ogg' => 'video', 'avi' => 'video', 'mov' => 'video', 'mkv' => 'video',
            'mp3' => 'audio', 'wav' => 'audio', 'aac' => 'audio', 'wma' => 'audio',
            'zip' => 'archive', 'rar' => 'archive', '7z' => 'archive',
            'pdf' => 'document', 'doc' => 'document', 'docx' => 'document', 'txt' => 'document', 'csv' => 'document', 'xls' => 'document', 'xlsx' => 'document', 'ods' => 'document',
        ];
        if (!isset($types[$extension])) throw \Illuminate\Validation\ValidationException::withMessages(['aiz_file' => 'Unsupported file type.']);
        $contents = file_get_contents($file->getRealPath());
        $mime = $file->getMimeType();
        if ($types[$extension] === 'image') {
            if ($extension === 'svg') {
                $contents = (new \enshrined\svgSanitize\Sanitizer)->sanitize($contents);
                if (!$contents) throw \Illuminate\Validation\ValidationException::withMessages(['aiz_file' => 'Choose a valid image.']);
                $mime = 'image/svg+xml';
            } else {
                if (@getimagesize($file->getRealPath()) === false) throw \Illuminate\Validation\ValidationException::withMessages(['aiz_file' => 'Choose a valid image.']);
                if (get_setting('disable_image_optimization') != 1) {
                    try {
                        $image = Image::make($file->getRealPath());
                        $image->resize(1500, 1500, function ($constraint) { $constraint->aspectRatio(); $constraint->upsize(); });
                        $contents = (string) $image->encode($extension);
                    } catch (\Throwable $e) {
                        // Original validated image remains usable when an optional image driver is unavailable.
                        \Log::debug('Seller image optimization skipped', ['reason' => $e->getMessage()]);
                    }
                }
            }
        }
        $disk = null;
        $path = 'uploads/all/'.\Illuminate\Support\Str::uuid().'.'.$extension;
        $written = false;
        try {
            $disk = Storage::disk(config('filesystems.default', 'local'));
            if (!$disk->put($path, $contents, ['visibility' => 'public', 'ContentType' => $mime])) throw new \RuntimeException('Upload storage write failed.');
            $written = true;
            $upload = new Upload;
            $upload->file_original_name = pathinfo(basename($file->getClientOriginalName()), PATHINFO_FILENAME);
            $upload->extension = $extension;
            $upload->file_name = $path;
            $upload->user_id = $request->user()->id;
            $upload->type = $types[$extension];
            $upload->file_size = strlen($contents);
            $upload->save();
            return response()->json(['result' => true, 'id' => $upload->id, 'url' => uploaded_asset($upload->id), 'message' => 'File uploaded successfully.']);
        } catch (\Throwable $e) {
            if ($written) {
                try { $disk->delete($path); } catch (\Throwable $cleanupError) { report($cleanupError); }
            }
            report($e);
            return response()->json(['result' => false, 'code' => 'upload_unavailable', 'message' => 'We could not save the file. Please try again.'], 503);
        }
    }

    public function destroy($id)
    {
        $upload = Upload::findOrFail($id);

        if (auth()->user()->user_type == 'seller' && $upload->user_id != auth()->user()->id) {
            return $this->failed(translate("You don't have permission for deleting this!"));
        }
        try {
            if (env('FILESYSTEM_DRIVER') == 's3') {
                Storage::disk('s3')->delete($upload->file_name);
                if (file_exists(public_path() . '/' . $upload->file_name)) {
                    unlink(public_path() . '/' . $upload->file_name);
                }
            } else {
                unlink(public_path() . '/' . $upload->file_name);
            }
            $upload->delete();
           return $this->success(translate('File deleted successfully'));
        } catch (\Exception $e) {
            $upload->delete();
            return $this->failed(translate('File deleted Failed'));
        }
        return $this->success(translate('File deleted successfully'));
    }

    public function bulk_uploaded_files_delete(Request $request)
    {
        if ($request->id) {
            foreach ($request->id as $file_id) {
                $this->destroy($file_id);
            }
            return 1;
        } else {
            return 0;
        }
    }

    public function get_preview_files(Request $request)
    {
        $ids = explode(',', $request->ids);
        $files = Upload::whereIn('id', $ids)->get();
        $new_file_array = [];
        foreach ($files as $file) {
            $file['file_name'] = my_asset($file->file_name);
            if ($file->external_link) {
                $file['file_name'] = $file->external_link;
            }
            $new_file_array[] = $file;
        }
        // dd($new_file_array);
        return $new_file_array;
        // return $files;
    }

    public function all_file()
    {
        $uploads = Upload::all();
        foreach ($uploads as $upload) {
            try {
                if (env('FILESYSTEM_DRIVER') == 's3') {
                    Storage::disk('s3')->delete($upload->file_name);
                    if (file_exists(public_path() . '/' . $upload->file_name)) {
                        unlink(public_path() . '/' . $upload->file_name);
                    }
                } else {
                    unlink(public_path() . '/' . $upload->file_name);
                }
                $upload->delete();
                flash(translate('File deleted successfully'))->success();
            } catch (\Exception $e) {
                $upload->delete();
                flash(translate('File deleted successfully'))->success();
            }
        }

        Upload::query()->truncate();

        return back();
    }

    //Download project attachment
    public function attachment_download($id)
    {
        $project_attachment = Upload::find($id);
        try {
            $file_path = public_path($project_attachment->file_name);
            return Response::download($file_path);
        } catch (\Exception $e) {
            flash(translate('File does not exist!'))->error();
            return back();
        }
    }
    //Download project attachment
    public function file_info(Request $request)
    {
        $file = Upload::findOrFail($request['id']);

        return (auth()->user()->user_type == 'seller')
            ? view('seller.uploads.info', compact('file'))
            : view('backend.uploaded_files.info', compact('file'));
    }
}
