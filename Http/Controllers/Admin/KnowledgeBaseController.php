<?php

namespace App\Http\Controllers\Admin;

use App\Events\CreatedLeaner;
use App\Imports\ProjectLeanersImport;
use App\Jobs\GoogleMeetEventDelete;
use App\Jobs\GoogleMeetEventUpdate;
use App\Models\Certificate;
use App\Models\KnowledgeBaseFolder;
use App\Models\Leaner;
use App\Models\KnowledgeBaseMaterial;
use App\Models\ProjectCertificate;
use App\Models\ProjectFolder;
use App\Models\ProjectLeaner;
use App\Models\ProjectRating;
use App\Models\ProjectSheet;
use Faker\Core\Number;
use Google\Service\Classroom\Material;
use GuzzleHttp\Promise\Create;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Intervention\Image\Constraint;
use Intervention\Image\Facades\Image as InterventionImage;
use Maatwebsite\Excel\Excel;
use TCG\Voyager\Facades\Voyager;
use TCG\Voyager\Http\Controllers\Controller;
use TCG\Voyager\Http\Controllers\VoyagerMediaController as BaseVoyagerMediaController;
use Exception;

class KnowledgeBaseController extends Controller
{
    /**
     * Get the guard to be used during authentication.
     *
     * @return \Illuminate\Contracts\Auth\StatefulGuard
     */
    protected function guard()
    {
        return Auth::guard(app('VoyagerGuard'));
    }

    public function index(Request $request, $id = null)
    {
        // Check permission
        $this->authorize('browse_knowledge-base');

        $company_id = Auth::user()->company_id ?? 0;

        $curr_folder = $id ? KnowledgeBaseFolder::where('id', $id)->first() : null;

        $folders = KnowledgeBaseFolder::query()
            ->where('parent_id', $id ?? 0 )
            ->where('company_id', $company_id)
            ->get();
        $materials = KnowledgeBaseMaterial::query()
            ->with(['owner'])
            ->where('folder_id', $id ?? null)
            ->where('company_id', $company_id)->get();

        return Voyager::view('admin.knowledge_base.index', compact('folders', 'materials', 'curr_folder'));
    }

    public function new_update_folder(Request $request)
    {
        // Check permission
        $this->authorize('edit_knowledge-base');

        $folder_name = $request->folder_name;
        $folder_id = $request->folder_id;
        $parent_folder_id = $request->parent_folder;

        $parent_folder = KnowledgeBaseFolder::whereId($parent_folder_id)->first();
        if(!$parent_folder){ $parent_folder_id = 0; }

        if($folder_id){
            $new_folder = KnowledgeBaseFolder::whereId($folder_id)->first();
            $new_folder->name = $folder_name;
        }else{
            $new_folder = new KnowledgeBaseFolder([
                'parent_id' => $parent_folder_id,
                'name' => $folder_name,
                'owner_id' => auth()->id(),
                'company_id' => auth()->user()->company_id,
            ]);
        }

        if ($new_folder && $new_folder->save()) {
            return redirect()->route('knowledge-base.index', $parent_folder_id ? ['id' => $parent_folder_id] : [])->with([
                'message'    => $folder_id ? __('voyager::generic.successfully_updated') : __('voyager::generic.successfully_created'),
                'alert-type' => 'success',
            ]);
        }

        return redirect()->back()->with([
            'message'    => __('voyager::media.error_creating_dir'),
            'alert-type' => 'error',
        ]);
    }

    public function delete(Request $request)
    {
        // Check permission
        $this->authorize('edit_knowledge-base');

        $folders = $request->get('folder', []);
        if(empty($folders)){ $folders = []; }
        foreach ($folders as $folder_id) {
            $folder = KnowledgeBaseFolder::where('id', $folder_id)->first();
            if(!$folder || !$folder->delete()){
                return redirect()->back()->with([
                    'message'    => __('voyager::media.error_deleting_folder'),
                    'alert-type' => 'error',
                ]);
            }
        }

        $materials = $request->get('material', []);
        if(empty($materials)){ $materials = []; }
        foreach ($materials as $material_id) {
            $material = KnowledgeBaseMaterial::where('id', $material_id)->first();
            if(!$material || !$material->delete()){
                return redirect()->back()->with([
                    'message'    => __('voyager::media.error_deleting_file'),
                    'alert-type' => 'error',
                ]);
            }
        }

        $parent_folder_id = $request->get('parent_id', '');
        return redirect()->route('knowledge-base.index', $parent_folder_id ? ['id' => $parent_folder_id] : [])->with([
            'message'    => __('voyager::generic.successfully_deleted'),
            'alert-type' => 'success',
        ]);
    }

    public function move(Request $request)
    {
        // Check permission
        $this->authorize('edit_knowledge-base');

        $parent_folder = $request->get('parent_folder') ?? 0;
        $dest = $request->get('destination') ?? 0;

        $success = true;

        foreach ($request->get('folders', []) as $folder_id) {
            $folder = KnowledgeBaseFolder::where('id', $folder_id)->where('company_id', \Auth::user()->company_id)->first();
            if($folder){
                $folder->parent_id = $dest;
                $success &= $folder->save();
            }
        }
        foreach ($request->get('materials', []) as $material_id) {
            $material = KnowledgeBaseMaterial::where('id', $material_id)->where('company_id', \Auth::user()->company_id)->first();
            if($material){
                $material->folder_id = $dest;
                $success &= $material->save();
            }
        }

        return redirect()->back()->with([
            'message'    => $success ? __('voyager::generic.successfully_updated') : __('voyager::generic.internal_error'),
            'alert-type' => $success ? 'success' : 'error',
        ]);
    }

    public function new_update_material(Request $request)
    {
        // Check permission
        $this->authorize('edit_knowledge-base');

        $material_id = $request->material_id;
        $material_file = $request->file('material_file');
        $parent_folder_id = $request->parent_folder;

        $parent_folder = KnowledgeBaseFolder::whereId($parent_folder_id)->first();
        if(!$parent_folder){ $parent_folder_id = null; }

        $err_message = '';

        if($material_id){
            $material = KnowledgeBaseMaterial::query()->where('id', $material_id)->first();
        }else{
            $material = new KnowledgeBaseMaterial([
                'owner_id' => auth()->id(),
                'company_id' => auth()->user()->company_id,
                'folder_id' => $parent_folder_id,
            ]);
        }

        if($material){
            $material->name = $request->material_name;
            $material->is_local = $request->material_type ?? 1;
            if($material->is_local){
                if($request->hasFile('material_file')){
                    $file = $request->file('material_file');
                    $filename = Str::random(32).'.'.$file->getClientOriginalExtension();
                    $disk = config('voyager.storage.disk', 'public');
                    //\File::ensureDirectoryExists( $disk . DIRECTORY_SEPARATOR . 'knowledge-base');
                    $file->storeAs('knowledge-base/', $filename, $disk);
                    $material->link = Storage::disk($disk)->url('knowledge-base/' . $filename);
                }elseif(empty($material->id)){
                    $err_message = 'Необходимо выбрать файл материала';
                }
            }else{
                $material->link = $request->material_link ?? '';
            }
            $material->save();
        }

        if ($err_message) {
            return redirect()->back()->with([
                'message'    => $err_message,
                'alert-type' => 'error',
            ]);
        }

        return redirect()->back()->with([
            'message'    => 'Данные были успешно сохранены',
            'alert-type' => 'success',
        ]);
    }

    public function material_data($id){
        $this->authorize('browse_knowledge-base');

        $data = [
            'name' => '',
            'id' => '',
            'local' => 1,
            'link' => ''
        ];
        if($id){
            $material = KnowledgeBaseMaterial::query()->where('id', $id)->firstOrFail();
            if($material && $material->company_id === auth()->user()->company_id)
            $data = [
                'name' => $material->name,
                'id' => $material->id,
                'local' => $material->is_local ? 1 : 0,
                'link' => $material->link
            ];
        }
        return $data;
    }

    /*public function edit_project($id){
        $this->authorize('edit_knowledge-base');

        $tab = request()->get('tab', 'main');
        $tabs = [
            'main' => __('project.project_main_info_tab'),
            'sheet' => __('project.project_sheet_tab'),
            'certificates' => 'Сертификаты',
            'users' => __('project.project_users_tab'),
            'reviews' => __('project.project_reviews_tab'),
        ];

        $isModelTranslatable = true;

        $project = KnowledgeBaseMaterial::query()->findOrFail($id);

        return Voyager::view('admin.project.edit', compact('project', 'tab', 'tabs'));
    }*/

    /*public function update_project(Request $request, $id){
        $this->authorize('edit_knowledge-base');

        $validated = $request->validate([
            'name' => 'required|max:255',
            'image' => 'image|mimes:jpeg,png,jpg,gif,bmp',
            //'folder_id' => 'required',
        ]);

        $project = KnowledgeBaseMaterial::query()->findOrFail($id);

        $project->name = $request->post('name', '');
        $project->descr = $request->post('descr', '');
        $project->folder_id = $request->post('folder_id', null);
        if($project->folder_id == 0){ $project->folder_id = null; }
        $project->valid_before = $request->post('valid_before', null);
        $project->type = $request->post('type', 0);

        if ($request->hasFile('image')) {
            if(!empty($project->image) && Storage::disk(config('voyager.storage.disk'))->exists($project->image)){
                if(Storage::disk(config('voyager.storage.disk'))->delete($project->image)){
                    $project->image = '';
                }
            }

            $file = $request->file('image');

            $filename = $id."_".Str::random(20);

            $image = InterventionImage::make($file)->orientate();

            $fullPath = 'projects' . DIRECTORY_SEPARATOR . $filename.'.'.$file->getClientOriginalExtension();

            $image = $image->resize(
                600,
                300,
                function (Constraint $constraint) {
                    $constraint->aspectRatio();
                    //$constraint->upsize();
                }
            )->encode($file->getClientOriginalExtension(), 90);


                Storage::disk(config('voyager.storage.disk'))->put($fullPath, (string) $image, 'public');
            //}

            $project->image = $fullPath;
        }

        $translations = $project->prepareTranslations($request);

        if($project->save()){
            // Save translations
            if (count($translations) > 0) {
                $project->saveTranslations($translations);
            }

            return redirect()->back()->with([
                'message'    => __('voyager::generic.successfully_updated'),
                'alert-type' => 'success',
            ]);
        }

        return redirect()->back()->with([
            'message'    => __('voyager::generic.whoopsie'),
            'alert-type' => 'error',
        ]);
    }*/

    public function file_remove(Request $request){
        try {
            // GET file name
            $filename = $request->get('filename');

            // GET record id
            $id = $request->get('id');

            // GET field name
            $field = $request->get('field');

            // GET multi value
            $multi = $request->get('multi');

            $project = KnowledgeBaseMaterial::query()->findOrFail($id);

            // Check if field exists
            if (!isset($project->{$field})) {
                throw new Exception(__('voyager::generic.field_does_not_exist'), 400);
            }

            // Check permission
            $this->authorize('edit_knowledge-base');

            $fileToRemove = null;
            if ($filename == $project->{$field}) {
                $fileToRemove = $project->{$field};
                $project->{$field} = null;
            } else {
                throw new Exception(__('voyager::media.file_does_not_exist'), 400);
            }

            if(!empty($fileToRemove) && Storage::disk(config('voyager.storage.disk'))->exists($fileToRemove)){
                Storage::disk(config('voyager.storage.disk'))->delete($fileToRemove);
            }

            $project->save();

            return response()->json([
                'data' => [
                    'status'  => 200,
                    'message' => __('voyager::media.file_removed'),
                ],
            ]);
        } catch (Exception $e) {
            $code = 500;
            $message = __('voyager::generic.internal_error');

            if ($e->getCode()) {
                $code = $e->getCode();
            }

            if ($e->getMessage()) {
                $message = $e->getMessage();
            }

            return response()->json([
                'data' => [
                    'status'  => $code,
                    'message' => $message,
                ],
            ], $code);
        }
    }
}
