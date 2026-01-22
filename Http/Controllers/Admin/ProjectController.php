<?php

namespace App\Http\Controllers\Admin;

use App\Events\CreatedLeaner;
use App\Imports\ProjectLeanersImport;
use App\Jobs\GoogleMeetEventDelete;
use App\Jobs\GoogleMeetEventUpdate;
use App\Models\Certificate;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectCertificate;
use App\Models\ProjectFolder;
use App\Models\ProjectLeaner;
use App\Models\ProjectRating;
use App\Models\ProjectSheet;
use Carbon\Carbon;
use Faker\Core\Number;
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

class ProjectController extends Controller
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
        $this->authorize('browse_projects');

        $company_id = Auth::user()->company_id ?? 0;

        $curr_folder = $id ? ProjectFolder::where('id', $id)->first() : null;

        $folders = ProjectFolder::where('parent_id', $id ?? 0 )->where('company_id', $company_id)->get();
        $projects = Project::whereFolderId($id ?? null)
            ->with(['leaners', 'user'])
            ->where('company_id', $company_id)->get();

        return Voyager::view('admin.project.index', compact('folders', 'projects', 'curr_folder'));
    }

    public function new_update_folder(Request $request)
    {
        // Check permission
        $this->authorize('edit_projects');

        $folder_name = $request->folder_name;
        $folder_id = $request->folder_id;
        $parent_folder_id = $request->parent_folder;

        $parent_folder = ProjectFolder::whereId($parent_folder_id)->first();
        if(!$parent_folder){ $parent_folder_id = 0; }

        if($folder_id){
            $new_folder = ProjectFolder::whereId($folder_id)->first();
            $new_folder->name = $folder_name;
        }else{
            $new_folder = new ProjectFolder([
                'parent_id' => $parent_folder_id,
                'name' => $folder_name,
                'owner_id' => auth()->id(),
                'company_id' => auth()->user()->company_id,
            ]);
        }

        if ($new_folder && $new_folder->save()) {
            return redirect()->route('projects.index', $parent_folder_id ? ['id' => $parent_folder_id] : [])->with([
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
        $this->authorize('edit_projects');

        $folders = $request->get('folder', []);
        if(empty($folders)){ $folders = []; }
        foreach ($folders as $folder_id) {
            $folder = ProjectFolder::whereId($folder_id);
            if(!$folder || !$folder->delete()){
                return redirect()->back()->with([
                    'message'    => __('voyager::media.error_deleting_folder'),
                    'alert-type' => 'error',
                ]);
            }
        }

        $projects = $request->get('project', []);
        if(empty($projects)){ $projects = []; }
        foreach ($projects as $project_id) {
            $project = Project::whereId($project_id);
            if(!$project || !$project->delete()){
                return redirect()->back()->with([
                    'message'    => __('voyager::media.error_deleting_file'),
                    'alert-type' => 'error',
                ]);
            }
        }

        $parent_folder_id = $request->get('parent_id', '');
        return redirect()->route('projects.index', $parent_folder_id ? ['id' => $parent_folder_id] : [])->with([
            'message'    => __('voyager::generic.successfully_deleted'),
            'alert-type' => 'success',
        ]);
    }

    public function move(Request $request)
    {
        // Check permission
        $this->authorize('edit_projects');

        $parent_folder = $request->get('parent_folder') ?? 0;
        $dest = $request->get('destination') ?? 0;

        $success = true;

        foreach ($request->get('folders', []) as $folder_id) {
            $folder = ProjectFolder::where('id', $folder_id)->where('company_id', \Auth::user()->company_id)->first();
            if($folder){
                $folder->parent_id = $dest;
                $success &= $folder->save();
            }
        }
        foreach ($request->get('projects', []) as $project_id) {
            $project = Project::where('id', $project_id)->where('company_id', \Auth::user()->company_id)->first();
            if($project){
                $project->folder_id = $dest;
                $success &= $project->save();
            }
        }

        return redirect()->back()->with([
            'message'    => $success ? __('voyager::generic.successfully_updated') : __('voyager::generic.internal_error'),
            'alert-type' => $success ? 'success' : 'error',
        ]);
    }

    public function new_project(Request $request)
    {
        // Check permission
        $this->authorize('edit_projects');

        $project_name = $request->project_name;
        $parent_folder_id = $request->parent_folder;

        $parent_folder = ProjectFolder::whereId($parent_folder_id)->first();
        if(!$parent_folder){ $parent_folder_id = null; }

        $new_project = new Project([
            'folder_id' => $parent_folder_id,
            'name' => $project_name,
            'owner_id' => auth()->id(),
            'company_id' => auth()->user()->company_id,
        ]);

        $project_url = '';
        if ($new_project && $new_project->save()) {
            return redirect()->route('projects.project', $new_project->id)->with([
                'message'    => __('voyager::generic.successfully_created'),
                'alert-type' => 'success',
            ]);
        }

        return redirect()->back()->with([
            'message'    => __('project.error_creating_project'),
            'alert-type' => 'error',
        ]);
    }

    public function edit_project($id){
        $this->authorize('edit_projects');

        $tab = request()->get('tab', 'main');
        $tabs = [
            'main' => __('project.project_main_info_tab'),
            'sheet' => __('project.project_sheet_tab'),
            'certificates' => 'Сертификаты',
            'users' => __('project.project_users_tab'),
            'reviews' => __('project.project_reviews_tab'),
        ];

        $isModelTranslatable = true;

        $project = Project::query()->findOrFail($id);

        return Voyager::view('admin.project.edit', compact('project', 'tab', 'tabs'));
    }

    public function update_project(Request $request, $id){
        $this->authorize('edit_projects');

        $validated = $request->validate([
            'name' => 'required|max:255',
            'image' => 'image|mimes:jpeg,png,jpg,gif,bmp',
            //'folder_id' => 'required',
        ]);

        $project = Project::query()->findOrFail($id);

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

            /*if ($this->is_animated_gif($file)) {
                Storage::disk(config('voyager.storage.disk'))->put($fullPath, file_get_contents($file), 'public');
                $fullPathStatic = $path.$filename.'-static.'.$file->getClientOriginalExtension();
                Storage::disk(config('voyager.storage.disk'))->put($fullPathStatic, (string) $image, 'public');
            } else {*/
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
    }

    public function sheet_order(Request $request, $id){
        $this->authorize('edit_projects');

        $project = Project::query()->findOrFail($id);

        $order = $request->post('order', '');
        $order = json_decode($order, false);
        foreach ($order as $ord=>$sid){
            ProjectSheet::where('id', '=', $sid)->update(['order' => $ord]);
        }
    }

    public function sheet_create($id){
        $this->authorize('edit_projects');

        $project = Project::query()->findOrFail($id);
        $type = request()->get('type', ProjectSheet::TYPE_TEXT);
        $sheet = new ProjectSheet(['type' => $type, 'project_id' => $project->id]);

        return Voyager::view('admin.project.sheet.update', compact('project', 'sheet'));
    }

    public function sheet_edit($id){
        $this->authorize('edit_projects');

        $sheet = ProjectSheet::query()->findOrFail($id);
        $project = $sheet->project;

        return Voyager::view('admin.project.sheet.update', compact('project', 'sheet'));
    }

    public function sheet_store(Request $request, $id){
        $this->authorize('edit_projects');

        $type = $request->post('type', ProjectSheet::TYPE_TEXT);

        switch ($type){
            case ProjectSheet::TYPE_TEXT:
                $validated = $request->validate([
                    'title' => 'required',
                    'text' => 'required',
                ], [], [
                    'title' => 'Заголовок',
                    'text' => 'Текст'
                ]);
                break;
            case ProjectSheet::TYPE_COURSE:
                $validated = $request->validate([
                    'course_id' => 'required',
                ], [], [
                    'course_id' => 'Курс'
                ]);
                break;
            case ProjectSheet::TYPE_TEST:
                $validated = $request->validate([
                    'data.test' => 'required',
                    'data.questions' => 'required|numeric|gt:0',
                ], [], [
                    'data.test' => 'Тест',
                    'data.questions' => 'Количество вопросов'
                ]);
                break;
            case ProjectSheet::TYPE_FILE:
                $validated = $request->validate([
                    'data.file' => 'required',
                    'title' => 'required',
                    'data.viewer' => 'required',
                ], [], [
                    'data.file' => 'Файл',
                    'title' => 'Заголовок',
                    'data.viewer' => 'Просмотрщик',
                ]);
                break;
            case ProjectSheet::TYPE_GOOGLE_MEET:
                $validated = $request->validate([
                    'title' => 'required',
                    'data.date_start' => 'required',
                    'data.date_end' => 'required',
                ], [], [
                    'title' => 'Заголовок',
                    'data.date_start' => 'Дата начала',
                    'data.date_end' => 'Дата завершения',
                ]);
                break;
            case ProjectSheet::TYPE_VIDEO:
                $validated = $request->validate([
                    'title' => 'required',
                    'data.link' => 'required',
                ], [], [
                    'title' => 'Заголовок',
                    'data.link' => 'Ссылка на видео',
                ]);
                break;
            case ProjectSheet::TYPE_SITUATIONAL_TASK:
                $validated = $request->validate([
                    'title' => 'required',
                    'text' => 'required',
                    'data.evaluations_count' => 'required',
                    'data.rating_length' => 'required',
                ], [], [
                    'title' => 'Заголовок',
                    'text' => 'Текст',
                    'data.evaluations_count' => 'Минимальное количество оценок',
                    'data.rating_length' => 'Шкала оценки',
                ]);
                break;
        }

        $project = Project::query()->findOrFail($id);
        $sheet = new ProjectSheet(['type' => $type, 'project_id' => $project->id]);

        $translations = [];
        if($type == ProjectSheet::TYPE_TEXT){
            $translations = $sheet->prepareTranslations($request);
        }

        $sheet->fill($request->all());

        if($type == ProjectSheet::TYPE_FILE && $request->hasFile('data.file')){
            $path = 'projects' . DIRECTORY_SEPARATOR . $sheet->project_id . DIRECTORY_SEPARATOR;

            /*if(!empty($settings['data[file]'])){
                $disk = Storage::disk(config('voyager.storage.disk'));
                if($disk->fileExists($settings[$key])){
                    $disk->delete($settings[$key]);
                }
                unset($settings[$key]);
            }*/
            $file = $request->file('data.file');
            $filename = 'sheet_file_'.Str::random(20).'.'.$file->getClientOriginalExtension();
            $fullPath = $path.$filename;
            $file->storeAs($path,
                $filename,
                config('voyager.storage.disk', 'public'));
            //Storage::disk(config('voyager.storage.disk'))->put($fullPath, (string) $image, 'public');
            $sheet_data = $sheet->data;
            $sheet_data['file'] = $fullPath;
            $sheet->data = $sheet_data;
        }

        if($type == ProjectSheet::TYPE_SITUATIONAL_TASK && $request->hasFile('data.files')){
            $path = 'projects' . DIRECTORY_SEPARATOR . $sheet->project_id . DIRECTORY_SEPARATOR;

            /*if(!empty($settings['data[file]'])){
                $disk = Storage::disk(config('voyager.storage.disk'));
                if($disk->fileExists($settings[$key])){
                    $disk->delete($settings[$key]);
                }
                unset($settings[$key]);
            }*/
            $files = $request->file('data.files');
            $sheet_data = $sheet->data;
            if(empty($sheet_data['files'])){ $sheet_data['files'] = []; }
            foreach ($files as $file){
                $key = Str::random(20);
                $filename = 'sheet_file_'.$key.'.'.$file->getClientOriginalExtension();
                $fullPath = $path.$filename;
                $file->storeAs($path,
                    $filename,
                    config('voyager.storage.disk', 'public'));
                //Storage::disk(config('voyager.storage.disk'))->put($fullPath, (string) $image, 'public');

                $sheet_data['files'][$key] = $fullPath;
            }
            $sheet->data = $sheet_data;
        }

        $max_ord = ProjectSheet::query()->where('project_id', '=', $sheet->project_id)->max('order') ?? 0;
        $sheet->order = $max_ord+1;

        if($sheet->save()){
            // Save translations
            if (count($translations) > 0) {
                $sheet->saveTranslations($translations);
            }

            GoogleMeetEventUpdate::dispatch($sheet);

            return redirect()->route("projects.project", ['id' => $id, 'tab' => 'sheet'])->with([
                'message'    => __('voyager::generic.successfully_updated'),
                'alert-type' => 'success',
            ]);
        }

        return redirect()->back()->with([
            'message'    => __('voyager::generic.whoopsie'),
            'alert-type' => 'error',
        ]);

    }

    public function sheet_update(Request $request, $id){
        $sheet = ProjectSheet::query()->findOrFail($id);

        $this->authorize('edit_projects');

        $sheet_data = $sheet->data;
        if(empty($sheet_data)){ $sheet_data = []; }

        switch ($sheet->type){
            case ProjectSheet::TYPE_TEXT:
                $validated = $request->validate([
                    'title' => 'required',
                    'text' => 'required',
                ], [], [
                    'title' => 'Заголовок',
                    'text' => 'Текст'
                ]);
                break;
            case ProjectSheet::TYPE_COURSE:
                $validated = $request->validate([
                    'course_id' => 'required',
                ], [], [
                    'course_id' => 'Курс'
                ]);
                break;
            case ProjectSheet::TYPE_TEST:
                $validated = $request->validate([
                    'data.test' => 'required',
                    'data.questions' => 'required|numeric|gt:0',
                ], [], [
                    'data.test' => 'Тест',
                    'data.questions' => 'Количество вопросов'
                ]);
                break;
            case ProjectSheet::TYPE_FILE:
                $validated = $request->validate([
                    'title' => 'required',
                    'data.viewer' => 'required',
                ], [], [
                    'title' => 'Заголовок',
                    'data.viewer' => 'Просмотрщик',
                ]);
                break;
            case ProjectSheet::TYPE_GOOGLE_MEET:
                $validated = $request->validate([
                    'title' => 'required',
                    'data.date_start' => 'required',
                    'data.date_end' => 'required',
                ], [], [
                    'title' => 'Заголовок',
                    'data.date_start' => 'Дата начала',
                    'data.date_end' => 'Дата завершения',
                ]);
                break;
            case ProjectSheet::TYPE_VIDEO:
                $validated = $request->validate([
                    'title' => 'required',
                    'data.link' => 'required',
                ], [], [
                    'title' => 'Заголовок',
                    'data.link' => 'Ссылка на видео',
                ]);
                break;
            case ProjectSheet::TYPE_SITUATIONAL_TASK:
                $validated = $request->validate([
                    'title' => 'required',
                    'text' => 'required',
                    'data.evaluations_count' => 'required',
                    'data.rating_length' => 'required',
                ], [], [
                    'title' => 'Заголовок',
                    'text' => 'Текст',
                    'data.evaluations_count' => 'Минимальное количество оценок',
                    'data.rating_length' => 'Шкала оценки',
                ]);
                break;
        }

        $translations = [];
        if($sheet->type == ProjectSheet::TYPE_TEXT){
            $translations = $sheet->prepareTranslations($request);
        }

        $sheet->fill($request->all());

        if($sheet->type == ProjectSheet::TYPE_FILE){
            $sheet_data['viewer'] = $sheet->data['viewer'] ?? 0;
            if($request->hasFile('data.file')){
                $path = 'projects' . DIRECTORY_SEPARATOR . $sheet->project_id . DIRECTORY_SEPARATOR;

                if(!empty($sheet_data['file'])){
                    $disk = Storage::disk(config('voyager.storage.disk', 'public'));
                    if($disk->fileExists($sheet_data['file'])){
                        $disk->delete($sheet_data['file']);
                    }
                    unset($sheet_data['file']);
                }

                $file = $request->file('data.file');
                $filename = 'sheet_file_'.Str::random(20).'.'.$file->getClientOriginalExtension();
                $fullPath = $path.$filename;
                $file->storeAs($path,
                    $filename,
                    config('voyager.storage.disk', 'public'));
                //Storage::disk(config('voyager.storage.disk'))->put($fullPath, (string) $image, 'public');
                $sheet_data['file'] = $fullPath;
            }
            $sheet->data = $sheet_data;
        }

        if($sheet->type == ProjectSheet::TYPE_GOOGLE_MEET){
            $sheet_data_new = $sheet->data;
            if(!empty($sheet_data['event_id'])){ $sheet_data_new['event_id'] = $sheet_data['event_id']; }
            if(!empty($sheet_data['meet_url'])){ $sheet_data_new['meet_url'] = $sheet_data['meet_url']; }
            $sheet->data = $sheet_data_new;
        }

        if($sheet->type == ProjectSheet::TYPE_SITUATIONAL_TASK && $request->hasFile('data.files')){
            $path = 'projects' . DIRECTORY_SEPARATOR . $sheet->project_id . DIRECTORY_SEPARATOR;

            /*if(!empty($settings['data[file]'])){
                $disk = Storage::disk(config('voyager.storage.disk'));
                if($disk->fileExists($settings[$key])){
                    $disk->delete($settings[$key]);
                }
                unset($settings[$key]);
            }*/
            $files = $request->file('data.files');
            if(!empty($files) && !is_array($files)){ $files = [$files]; }

            if(empty($sheet_data['files'])){ $sheet_data['files'] = []; }
            foreach ($files as $file){
                $key = Str::random(20);
                $filename = 'sheet_file_'.$key.'.'.$file->getClientOriginalExtension();
                $fullPath = $path.$filename;
                $file->storeAs($path,
                    $filename,
                    config('voyager.storage.disk', 'public'));
                //Storage::disk(config('voyager.storage.disk'))->put($fullPath, (string) $image, 'public');

                $sheet_data['files'][$key] = $fullPath;
            }
            $sheet->data = $sheet_data;
        }

        if($sheet->save()){
            // Save translations
            if (count($translations) > 0) {
                $sheet->saveTranslations($translations);
            }

            GoogleMeetEventUpdate::dispatch($sheet);

            return redirect()->route("projects.project", ['id' => $sheet->project_id, 'tab' => 'sheet'])->with([
                'message'    => __('voyager::generic.successfully_updated'),
                'alert-type' => 'success',
            ]);
        }

        return redirect()->back()->with([
            'message'    => __('voyager::generic.whoopsie'),
            'alert-type' => 'error',
        ]);

    }

    public function sheet_delete(ProjectSheet $sheet){
        $this->authorize('edit_projects');

        $project_id = $sheet->project_id;

        if($sheet->type === ProjectSheet::TYPE_GOOGLE_MEET && !empty($sheet->data['event_id'])){
            GoogleMeetEventDelete::dispatch($sheet->data['event_id']);
        }

        if($sheet->type === ProjectSheet::TYPE_FILE && !empty($sheet->data['file'])){
            $disk = Storage::disk(config('voyager.storage.disk', 'public'));
            if($disk->fileExists($sheet->data['file'])){
                $disk->delete($sheet->data['file']);
            }
        }

        if($sheet->type == ProjectSheet::TYPE_SITUATIONAL_TASK && !empty($sheet->data['files']) && is_array($sheet->data['files'])){
            $disk = Storage::disk(config('voyager.storage.disk', 'public'));
            foreach ($sheet->data['files'] as $file){
                if($disk->fileExists($file)){
                    $disk->delete($file);
                }
            }
        }

        $sheet->deleteAttributeTranslation('text');
        $sheet->delete();

        return redirect()
            ->route('projects.project', ['id' => $project_id, 'tab' => 'sheet'])
            ->with([
                'message'    => __('voyager::generic.successfully_deleted'),
                'alert-type' => 'success',
            ]);
    }

    public function sheet_delete_file(ProjectSheet $sheet, string $file){
        $sheet_data = $sheet->data;
        if($sheet->type === ProjectSheet::TYPE_SITUATIONAL_TASK && !empty($sheet_data['files']) && !empty($sheet_data['files'][$file])){
            $disk = Storage::disk(config('voyager.storage.disk', 'public'));

            if($disk->fileExists($sheet_data['files'][$file])){
                $disk->delete($sheet_data['files'][$file]);
            }
            unset($sheet_data['files'][$file]);

            $sheet->data = $sheet_data;
            $sheet->save();

            return redirect()->back()->with([
                'message'    => 'Файл был успешно удален',
                'alert-type' => 'success',
            ]);
        }

        return redirect()->back()->with([
            'message'    => __('voyager::generic.whoopsie'),
            'alert-type' => 'error',
        ]);
    }

    public function leaner_store(Request $request, Project $project){
        $this->authorize('edit_projects');

        $success = $request->validate([
            'email' => 'required|email',
            //'text' => 'required',
        ]);

        //$project = Project::query()->findOrFail($id);
        //$project->fill($request->all());

        $leaner = Leaner::query()->where('email', '=', $request->post('email', ''))->first();
        if($leaner){
            $projectLeaner = ProjectLeaner::query()
                ->where('project_id', '=', $project->id)
                ->where('leaner_id', '=', $leaner->id)
                ->first();
            if($projectLeaner){
                return response()->json([
                    'success' => false,
                    'message' => __('project.current_user_exists_in_project_error')
                ]);
            }
        }else{
            $password = Str::random(8);
            $leaner = new Leaner();
            $leaner->fill($request->all());
            $leaner->orig_password = $password;
            $leaner->password = Hash::make($password);
            $leaner->latest_company_id = $project->company_id ?? null;
            if(!$leaner->save()){
                return response()->json([
                    'success' => false,
                    'message' => __('project.leaner_add_error')
                ]);
            }

            event(new CreatedLeaner($leaner));
        }

        if($leaner?->id){
            $projectLeaner = new ProjectLeaner();
            $projectLeaner->project()->associate($project);
            $projectLeaner->leaner()->associate($leaner);
            if($projectLeaner->save()){
                $meetingSheets = $project->sheets()->where('project_sheets.type', ProjectSheet::TYPE_GOOGLE_MEET)->get();
                foreach ($meetingSheets as $sheet){
                    GoogleMeetEventUpdate::dispatch($sheet, $leaner);
                }
                return response()->json([
                    'success' => true,
                    'message' => __('project.user_successfully_added')
                ]);
            }
        }

        return response()->json([
            'success' => false,
            'message' => ''
        ]);
    }

    public function leaners_data(Project $project){
        $this->authorize('browse_projects');

        //$project = Project::query()->findOrFail($id);
        //$query = ProjectLeaner::with(['leaner']);
        $query = ProjectLeaner::query()
            ->join('leaners', 'leaners.id', '=', 'project_leaners.leaner_id')
            ->select(['project_leaners.project_id',
                'project_leaners.leaner_id',
                'project_leaners.mail_send_at',
                'project_leaners.created_at',
                'project_leaners.state',
                'leaners.name as leaner_name',
                'leaners.email as leaner_email',
                'leaners.phone as leaner_phone',
            ])->where('project_leaners.project_id', '=', $project->id);
        return datatables()->of($query)
            ->setRowId('leaner{{$leaner_id}}')
            ->addColumn('created_at_formatted', function(ProjectLeaner $leaner){
                return $leaner->created_at?->format('d.m.Y H:i:s');
            }, 'created_at')
            ->addColumn('mail_send_at_formatted', function(ProjectLeaner $leaner){
                return $leaner->mail_send_at?->format('d.m.Y H:i:s');
            }, 'mail_send_at')
            ->toJson();
    }

    public function leaner_delete(Project $project){
        $this->authorize('edit_projects');

        \DB::table('project_leaners')->where('project_id', '=', $project->id)
            ->where('leaner_id', '=', request()->post('leaner_id'))
            ->delete();

        $meetingSheets = $project->sheets()->where('project_sheets.type', ProjectSheet::TYPE_GOOGLE_MEET)->get();
        foreach ($meetingSheets as $sheet){
            GoogleMeetEventUpdate::dispatch($sheet, null, false);
        }

        return redirect()
            ->route('projects.project', ['id' => $project->id, 'tab' => 'users'])
            ->with([
                'message'    => __('voyager::generic.successfully_deleted'),
                'alert-type' => 'success',
            ]);
    }

    public function media_remove(Request $request){
        try {
            // GET file name
            $filename = $request->get('filename');

            // GET record id
            $id = $request->get('id');

            // GET field name
            $field = $request->get('field');

            // GET multi value
            $multi = $request->get('multi');

            $project = Project::query()->findOrFail($id);

            // Check if field exists
            if (!isset($project->{$field})) {
                throw new Exception(__('voyager::generic.field_does_not_exist'), 400);
            }

            // Check permission
            $this->authorize('edit_projects');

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

    public function reviews_data(Project $project){
        $this->authorize('browse_projects');

        $query = ProjectRating::query()
            ->join('leaners', 'leaners.id', '=', 'project_ratings.leaner_id')
            ->select(['project_ratings.created_at',
                'project_ratings.leaner_id',
                'project_ratings.rating',
                'project_ratings.descr',
                'leaners.name as leaner_name',
                'leaners.email as leaner_email',
                'leaners.phone as leaner_phone',
            ])->where('project_ratings.project_id', '=', $project->id);
        return datatables()->of($query)
            ->setRowId('ratings_{{$leaner_id}}')
            ->addColumn('created_at_formatted', function(ProjectRating $rating){
                return $rating->created_at?->format('d.m.Y H:i:s');
            }, 'created_at')
            ->toJson();
    }

    public function import_leaners(Request $request, Project $project){
        $validated = $request->validate([
            'file' => 'file|mimes:xlsx,xls,csv',
        ]);

        if ($request->hasFile('file')) {
            //(new ProjectLeanersImport($project))->queue($request->file('file'));
            (new ProjectLeanersImport($project))->import($request->file('file'));
            //Excel::queueImport(new ProjectLeanersImport($project), );

            return redirect()
                ->route('projects.project', ['id' => $project->id, 'tab' => 'users'])
                ->with([
                    'message'    => __('voyager::generic.successfully_added_new'),
                    'alert-type' => 'success',
                ]);
        }

        return redirect()
            ->route('projects.project', ['id' => $project->id, 'tab' => 'users'])
            ->with([
                'message'    => 'voyager::generic.internal_error',
                'alert-type' => 'error',
            ]);
    }

    public function search_leaner(Request $request, Project $project){
        $projectLeaners = $project->leaners()->pluck('leaner_id')->toArray();

        $leaners = Leaner::query()
            ->select(['leaners.id', 'leaners.name', 'leaners.email', DB::raw('CONCAT(leaners.name, " (", leaners.email, ")") as text')])
            ->leftJoin('project_leaners', 'project_leaners.leaner_id', '=', 'leaners.id')
            ->leftJoin('projects', 'projects.id', '=', 'project_leaners.project_id')
            ->where('projects.company_id', $project->company_id)
            ->groupBy('leaners.id');

        $text = $request->get('s', '');

        if($text){
            $leaners
                ->where('leaners.name', 'LIKE', '%'.$text.'%')
                ->orWhere('leaners.email', 'LIKE', '%'.$text.'%');
        }

        $leaners = $leaners->get()->toArray();

        foreach ($leaners as $idx=>$leaner){
            if(in_array($leaner['id'], $projectLeaners)){
                $leaners[$idx]['disabled'] = true;
            }
        }
        /*
         "results": [
            {
              "id": 1,
              "text": "Option 1"
            },
            {
              "id": 2,
              "text": "Option 2"
            }
          ],
         * */
        return ['results' => $leaners];
    }

    public function certificates_data(Project $project){
        $this->authorize('browse_projects');

        $events = ProjectCertificate::getEvents();

        $query = ProjectCertificate::query()
            ->join('certificates', 'certificates.id', '=', 'project_certificates.certificate_id')
            ->select([
                'certificates.name as cert_name',
                'project_certificates.event',
                'project_certificates.data',
                'project_certificates.id',
            ])->where('project_certificates.project_id', '=', $project->id);
        return datatables()->of($query)
            ->setRowId('certificate{{$id}}')
            ->addColumn('event_name', function(ProjectCertificate $projectCertificate) use ($events){
                $event_names = [];
                $cert_events = $projectCertificate->event;
                if(!is_array($cert_events)){ $cert_events = [$cert_events]; }
                foreach ($cert_events as $cert_event){
                    if(!empty($events[$cert_event])){
                        $event_names[] = $events[$cert_event];
                    }
                }
                return implode(", ", $event_names);
            }, 'event')
            ->addColumn('certificate_date', function(ProjectCertificate $projectCertificate){
                if(!empty($projectCertificate->data['date'])){
                    return date_create_from_format("Y-m-d", $projectCertificate->data['date'])->format("d.m.Y");
                }
                return '';
            }, 'data.date')
            ->toJson();
    }

    public function certificate_store(Request $request, Project $project){
        $this->authorize('edit_projects');

        $success = $request->validate([
            'certificate_id' => 'required',
            'event' => 'required',
            'data.date' => 'date',
        ], [], [
            'certificate_id' => 'Сертификат',
            'event' => 'Событие'
        ]);

        $certificate = Certificate::query()->where('id', $request->post('certificate_id', ''))->first();
        if($certificate){
            $projectCertificate = new ProjectCertificate();
            $projectCertificate->event = array_map('intval', $request->post('event', [ProjectCertificate::EVENT_FINISH_PROJECT]));
            $projectCertificate->project()->associate($project);
            $projectCertificate->certificate()->associate($certificate);

            $data = array_merge($certificate->data ?? [], $request->post('data', []));
            $certificate->data = $data;

            if($projectCertificate->save()){
                return response()->json([
                    'success' => true,
                    'message' => 'Сертификат был успешно добавлен',
                    //'redirect' => route('projects.project', ['id' => $projectCertificate->project_id, 'tab' => 'certificates']),
                ]);
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'Возникла ошибка при добавлении сертификата'
        ]);
    }

    public function certificate_delete(ProjectCertificate $certificate){
        $this->authorize('edit_projects');

        $project_id = $certificate->project_id;
        $certificate->delete();

        return redirect()
            ->route('projects.project', ['id' => $project_id, 'tab' => 'certificates'])
            ->with([
                'message'    => __('voyager::generic.successfully_deleted'),
                'alert-type' => 'success',
            ]);
    }

    public function certificate_edit(ProjectCertificate $certificate){
        $this->authorize('edit_projects');

        $certificates = Certificate::query()->where('company_id', $certificate?->project?->company_id)->get();
        $events = ProjectCertificate::getEvents();

        return view('admin.project.certificate.update', compact('certificate', 'certificates', 'events'));
    }

    public function certificate_update(Request $request, ProjectCertificate $certificate){
        $this->authorize('edit_projects');

        $success = $request->validate([
            'certificate_id' => 'required',
            'event' => 'required',
            'data.date' => 'date',
        ], [], [
            'certificate_id' => 'Сертификат',
            'event' => 'Событие'
        ]);

        $certificate->certificate_id = $request->post('certificate_id', '');
        $certificate->event = array_map('intval', $request->post('event', []));
        $data = array_merge($certificate->data ?? [], $request->post('data', []));
        $certificate->data = $data;

        if($certificate->save()){
            return redirect()->route('projects.project', ['id' => $certificate->project_id, 'tab' => 'certificates'])->with([
                'alert-type' => 'success',
                'message' => 'Сертификат был успешно изменен',
            ]);
        }

        return redirect()->back()->with([
            'alert-type' => 'error',
            'message' => 'Сертификат был успешно изменен',
        ]);
    }

    public function events_calendar(){
        return view('admin.project.events_calendar');
    }

    public function events_calendar_list(Request $request){
        $start = $request->post('start', '');
        $end = $request->post('end', '');

        $events = [];

        $sheets = ProjectSheet::query()
            ->select([
                //'project_sheets.id',
                //'project_sheets.project_id',
                DB::raw('CONCAT(projects.name, " (", project_sheets.title, ")") as title'),
                DB::raw('STR_TO_DATE(JSON_EXTRACT(project_sheets.data, \'$.date_end\'), \'"%d.%m.%Y %H:%i"\') as end'),
                DB::raw('STR_TO_DATE(JSON_EXTRACT(project_sheets.data, \'$.date_start\'), \'"%d.%m.%Y %H:%i"\') as start'),
                DB::raw('REPLACE(JSON_EXTRACT(project_sheets.data, \'$.meet_url\'), \'"\', \'\') as url')
            ])
            ->join('projects', 'projects.id', '=', 'project_sheets.project_id')
            ->where('project_sheets.type', ProjectSheet::TYPE_GOOGLE_MEET)
            ->where('projects.company_id', \auth()->user()->company_id);

        if(!empty($start)){
            $sheets->having('end', '>=', $start);
        }
        if(!empty($end)){
            $sheets->having('start', '<=', $end);
        }

        $events = $sheets->get()->toArray();


        return response()->json($events);
    }
}
