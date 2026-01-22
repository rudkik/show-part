<?php

namespace App\Http\Controllers\Admin;

use App\Events\CreatedLeaner;
use App\Imports\ProjectLeanersImport;
use App\Jobs\GoogleMeetEventDelete;
use App\Jobs\GoogleMeetEventUpdate;
use App\Models\Certificate;
use App\Models\Chip;
use App\Models\Document;
use App\Models\DocumentAssignment;
use App\Models\DocumentField;
use App\Models\DocumentFieldVariant;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectCertificate;
use App\Models\ProjectFolder;
use App\Models\ProjectLeaner;
use App\Models\ProjectRating;
use App\Models\ProjectSheet;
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
use Yajra\DataTables\DataTables;

class DocumentController extends Controller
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

    public function index()
    {
        // Check permission
        $this->authorize('browse_documents');

        return Voyager::view('admin.document.index');
    }

    public function list(Request $request){
        $this->authorize('browse_documents');

        $data  = Document::get();
        return Datatables::of($data)
            ->addColumn('created_at_formatted', function($data){
                return $data->created_at->format("d.m.Y H:i:s");
            })
            ->addColumn('action', function($data){
                return '<div id="bread-actions">
                    <div class="d-flex justify-content-end">
                <a href="'.route('documents.delete', $data->id).'" class="btn btn-sm btn-danger pull-right delete" data-name="'.$data->name.'">
                    <i class="voyager-trash"></i> <span class="hidden-xs hidden-sm">'.__('voyager::generic.delete').'</span>
                </a>
                <a href="'.route('documents.update', $data->id).'" class="btn btn-sm btn-primary pull-right">
                    <i class="voyager-edit"></i> <span class="hidden-xs hidden-sm">'.__('voyager::generic.edit').'</span>
                </a></div></div>';
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    public function create(){
        $this->authorize('browse_documents');

        $document  = new Document();
        $tabs = [];
        $tab = 'main';

        return Voyager::view('admin.document.edit', compact('document', 'tabs', 'tab'));
    }

    public function store(Request $request){
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            //'slug' => ['string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }
        try{
            $document = Document::create(['name' => $request->name, 'slug' => $request->slug]);
            if($document){
                $translations = $document->prepareTranslations($request);
                if (count($translations) > 0) {
                    $document->saveTranslations($translations);
                }

                return redirect()->route('documents.update', $document->id)->with([
                    'message'    => 'Документ был успешно добавлен!',
                    'alert-type' => 'success'
                ]);
            }else{
                return redirect()->back()->with([
                    'message'    => 'Возникла ошибка при добавлении документа! Попробуйте еще раз.',
                    'alert-type' => 'error'
                ]);
            }
        }catch (\Exception $e) {
            $bug = $e->getMessage();
            return redirect()->back()->with([
                'message'    => $bug,
                'alert-type' => 'error'
            ]);
        }
    }

    public function update(Request $request, Document $document){
        $this->authorize('browse_documents');

        $tabs = [
            'main' => 'Общая информация',
            'positions' => 'Разрешенные должности',
            'fields' => 'Поля',
            'assignment' => 'Процесс согласования',
        ];
        $tab = $request->get('tab', 'main');

        return Voyager::view('admin.document.edit', compact('document', 'tabs', 'tab'));
    }

    public function edit(Request $request){
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            //'slug' => ['string', 'max:255'],
            'id'   => 'required'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }
        try{
            $document = Document::find($request->id);

            $document->update([
                'name' => $request->name,
                'slug' => $request->slug,
            ]);

            $translations = $document->prepareTranslations($request);
            if (count($translations) > 0) {
                $document->saveTranslations($translations);
            }

            return redirect()->route('documents.index')->with([
                'message'    => 'Документ был успешно обновлен!',
                'alert-type' => 'success'
            ]);
        }catch (\Exception $e) {
            $bug = $e->getMessage();
            return redirect()->back()->with([
                'message'    => $bug,
                'alert-type' => 'error'
            ]);
        }
    }

    public function editPositions(Request $request){
        $validator = Validator::make($request->all(), [
            //'name' => ['required', 'string', 'max:255'],
            //'slug' => ['string', 'max:255'],
            'id'   => 'required'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }
        try{
            $document = Document::find($request->id);

            $document->update([
                'positions' => $request->positions,
            ]);

            return redirect()->back()->with([
                'message'    => 'Разрешенные должности были успешно обновлены!',
                'alert-type' => 'success'
            ]);
        }catch (\Exception $e) {
            $bug = $e->getMessage();
            return redirect()->back()->with([
                'message'    => $bug,
                'alert-type' => 'error'
            ]);
        }
    }

    public function delete(Request $request, Document $document){
        $this->authorize('browse_documents');

        $document->delete();

        return redirect()
            ->route('documents.index')
            ->with([
                'message'    => __('voyager::generic.successfully_deleted'),
                'alert-type' => 'success',
            ]);
    }

    public function field_create(Request $request, Document $document, DocumentAssignment $assignment = null){
        $this->authorize('browse_documents');

        $type = $request->type ?? DocumentField::TYPE_TEXT;
        $field  = new DocumentField(['type' => $type]);
        $field->assignment()->associate($assignment);
        $tabs = [];
        $tab = 'main';

        return Voyager::view('admin.document.field.edit', compact('document', 'field', 'type', 'tabs', 'tab'));
    }

    public function field_store(Request $request, Document $document, DocumentAssignment $assignment = null){
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'type' => 'required'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }
        try{
            $max_ord = DocumentField::query()
                ->where('document_id', $document->id);
            if(!empty($assignment)){
                $max_ord->where('document_assignment_id', $assignment->id);
            }
            $max_ord = $max_ord->max('order');
            if(is_numeric($max_ord)){ $max_ord++; }else{ $max_ord=0; }

            $field = DocumentField::create([
                'title' => $request->title,
                'document_id' => $document->id,
                'document_assignment_id' => $assignment->id,
                'type' => $request->type,
                'settings' => $request->settings,
                'order' => $max_ord,
            ]);
            if($field){
                $translations = $field->prepareTranslations($request);
                if (count($translations) > 0) {
                    $field->saveTranslations($translations);
                }

                return redirect()->route('documents.fields.update', $field->id)->with([
                    'message'    => 'Поле было успешно добавлено!',
                    'alert-type' => 'success'
                ]);
            }else{
                return redirect()->back()->with([
                    'message'    => 'Возникла ошибка при добавлении поля в документ! Попробуйте еще раз.',
                    'alert-type' => 'error'
                ]);
            }
        }catch (\Exception $e) {
            $bug = $e->getMessage();
            return redirect()->back()->with([
                'message'    => $bug,
                'alert-type' => 'error'
            ]);
        }
    }

    public function field_update(Request $request, DocumentField $field){
        $this->authorize('browse_documents');

        $document = $field->document;
        $tabs = [
            'main' => 'Общая информация',
        ];
        if(in_array($field->type, [DocumentField::TYPE_RADIO, DocumentField::TYPE_CHECKBOX, DocumentField::TYPE_DROPDOWN, DocumentField::TYPE_SELECT2])){
            $tabs['variants'] = 'Варианты ответа';
        }
        $tab = $request->get('tab', 'main');

        return Voyager::view('admin.document.field.edit', compact('document', 'field', 'tabs', 'tab'));
    }

    public function field_edit(Request $request){
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            //'slug' => ['string', 'max:255'],
            'id'   => 'required'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }
        try{
            $field = DocumentField::find($request->id);

            $field->update([
                'title' => $request->title,
                //'slug' => $request->slug,
                'settings' => $request->settings,
            ]);

            $translations = $field->prepareTranslations($request);
            if (count($translations) > 0) {
                $field->saveTranslations($translations);
            }

            return redirect()->route('documents.update', ['document' => $field->document_id, 'tab' => 'fields'])->with([
                'message'    => 'Поле было успешно обновлено!',
                'alert-type' => 'success'
            ]);
        }catch (\Exception $e) {
            $bug = $e->getMessage();
            return redirect()->back()->with([
                'message'    => $bug,
                'alert-type' => 'error'
            ]);
        }
    }

    public function field_order(Request $request, Document $document){
        $this->authorize('browse_documents');

        $order = $request->post('order', '');
        $order = json_decode($order, false);
        foreach ($order as $ord=>$fid){
            DocumentField::where('id', '=', $fid)
                ->where('document_id', $document->id)
                ->update(['order' => $ord]);
        }
    }

    public function field_delete(Request $request, DocumentField $field){
        $this->authorize('browse_documents');

        $field->deleteAttributeTranslation('title');
        $field->delete();

        return redirect()
            ->route('documents.update', ['document' => $field->document_id, 'tab' => 'fields'])
            ->with([
                'message'    => __('voyager::generic.successfully_deleted'),
                'alert-type' => 'success',
            ]);
    }

    public function field_variant_create(Request $request, DocumentField $field){
        $this->authorize('browse_documents');
        $variant  = new DocumentFieldVariant(['field_id' => $field->id]);
        $variant->field()->associate($field);
        return Voyager::view('admin.document.field.variant.edit', compact('variant'));
    }

    public function field_variant_store(Request $request, DocumentField $field){
        $this->authorize('browse_documents');

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }
        try{
            $max_ord = DocumentFieldVariant::query()->where('field_id', $field->id)->max('order');
            if(is_numeric($max_ord)){ $max_ord++; }else{ $max_ord=0; }
            $variant = DocumentFieldVariant::create(['title' => $request->title, 'field_id' => $field->id, 'order' => $max_ord]);
            if($variant){
                $translations = $variant->prepareTranslations($request);
                if (count($translations) > 0) {
                    $variant->saveTranslations($translations);
                }

                return redirect()->route('documents.fields.update', ['field' => $field->id, 'tab' => 'variants'])->with([
                    'message'    => 'Поле было успешно добавлено!',
                    'alert-type' => 'success'
                ]);
            }else{
                return redirect()->back()->with([
                    'message'    => 'Возникла ошибка при добавлении поля в документ! Попробуйте еще раз.',
                    'alert-type' => 'error'
                ]);
            }
        }catch (\Exception $e) {
            $bug = $e->getMessage();
            return redirect()->back()->with([
                'message'    => $bug,
                'alert-type' => 'error'
            ]);
        }
    }

    public function field_variant_update(Request $request, DocumentFieldVariant $variant){
        $this->authorize('browse_documents');

        return Voyager::view('admin.document.field.variant.edit', compact('variant'));
    }

    public function field_variant_edit(Request $request){
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            //'slug' => ['string', 'max:255'],
            'id'   => 'required'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }
        try{
            $variant = DocumentFieldVariant::find($request->id);

            $variant->update([
                'title' => $request->title,
            ]);

            $translations = $variant->prepareTranslations($request);
            if (count($translations) > 0) {
                $variant->saveTranslations($translations);
            }

            return redirect()->route('documents.fields.update', ['field' => $variant->field, 'tab' => 'variants'])->with([
                'message'    => 'Вариант ответа был успешно обновлен!',
                'alert-type' => 'success'
            ]);
        }catch (\Exception $e) {
            $bug = $e->getMessage();
            return redirect()->back()->with([
                'message'    => $bug,
                'alert-type' => 'error'
            ]);
        }
    }

    public function field_variant_order(Request $request, DocumentField $field){
        $this->authorize('browse_documents');

        $order = $request->post('order', '');
        $order = json_decode($order, false);
        foreach ($order as $ord=>$vid){
            DocumentFieldVariant::where('id', '=', $vid)
                ->where('field_id', $field->id)
                ->update(['order' => $ord]);
        }
    }

    public function field_variant_delete(Request $request, DocumentFieldVariant $variant){
        $this->authorize('browse_documents');

        $variant->deleteAttributeTranslation('title');
        $variant->delete();

        return redirect()
            ->route('documents.fields.update', ['field' => $variant->field_id, 'tab' => 'variants'])
            ->with([
                'message'    => __('voyager::generic.successfully_deleted'),
                'alert-type' => 'success',
            ]);
    }

    public function assignment_create(Request $request, Document $document){
        $this->authorize('browse_documents');

        $assignment  = new DocumentAssignment();
        $assignment->document()->associate($document);

        $tabs = [];
        $tab = 'main';

        return Voyager::view('admin.document.assignment.edit', compact('assignment', 'tabs', 'tab'));
    }

    public function assignment_store(Request $request, Document $document){
        $validator = Validator::make($request->all(), [
            'name' => 'required',
            //'positions' => 'required',
            //'type' => 'required',
        ], [], [
            'name' => 'Название',
            'positions' => 'Должности',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }
        try{
            $assignment_type = $request->type ?? DocumentAssignment::TYPE_APPROVED;
            if(empty($request->document_assignment_id)){ $assignment_type = DocumentAssignment::TYPE_APPROVED; }

            $positions = $request->positions ?? null;
            if(is_array($positions)){ $positions = array_map('intval', $positions); }

            $assignment = DocumentAssignment::create([
                'name' => $request->name,
                'document_id' => $document->id,
                'document_assignment_id' => $request->document_assignment_id ?? null,
                'type' => $assignment_type,
                'positions' => $positions,
            ]);
            if($assignment){
                $translations = $assignment->prepareTranslations($request);
                if (count($translations) > 0) {
                    $assignment->saveTranslations($translations);
                }

                return redirect()->route('documents.assignment.update', $assignment->id)->with([
                    'message'    => 'Этап был успешно добавлен!',
                    'alert-type' => 'success'
                ]);
            }else{
                return redirect()->back()->with([
                    'message'    => 'Возникла ошибка при добавлении этапа согласования! Попробуйте еще раз.',
                    'alert-type' => 'error'
                ]);
            }
        }catch (\Exception $e) {
            $bug = $e->getMessage();
            return redirect()->back()->with([
                'message'    => $bug,
                'alert-type' => 'error'
            ]);
        }
    }

    public function assignment_update(Request $request, DocumentAssignment $assignment){
        $this->authorize('browse_documents');

        $tabs = [
            'main' => 'Общая информация',
            'fields' => 'Дополнительные поля'
        ];
        $tab = $request->get('tab', 'main');

        return Voyager::view('admin.document.assignment.edit', compact('assignment', 'tabs', 'tab'));
    }

    public function assignment_edit(Request $request, DocumentAssignment $assignment){
        $validator = Validator::make($request->all(), [
            'name' => 'required',
            //'positions' => 'required',
            //'type' => 'required',
        ], [], [
            'name' => 'Название',
            'positions' => 'Должности',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }
        try{
            $assignment_type = $request->type ?? DocumentAssignment::TYPE_APPROVED;
            if(empty($request->document_assignment_id)){ $assignment_type = DocumentAssignment::TYPE_APPROVED; }

            $positions = $request->positions ?? null;
            if(is_array($positions)){ $positions = array_map('intval', $positions); }

            $assignment->update([
                'name' => $request->name,
                'positions' => $positions,
                'document_assignment_id' => $request->document_assignment_id ?? null,
                'type' => $assignment_type,
            ]);

            $translations = $assignment->prepareTranslations($request);
            if (count($translations) > 0) {
                $assignment->saveTranslations($translations);
            }

            return redirect()->route('documents.assignment.update', $assignment->id)->with([
                'message'    => 'Этап был успешно обновлен!',
                'alert-type' => 'success'
            ]);
        }catch (\Exception $e) {
            $bug = $e->getMessage();
            return redirect()->back()->with([
                'message'    => $bug,
                'alert-type' => 'error'
            ]);
        }
    }

    public function assignment_delete(Request $request, DocumentField $field){
        $this->authorize('browse_documents');

        $field->deleteAttributeTranslation('title');
        $field->delete();

        return redirect()
            ->route('documents.update', ['document' => $field->document_id, 'tab' => 'fields'])
            ->with([
                'message'    => __('voyager::generic.successfully_deleted'),
                'alert-type' => 'success',
            ]);
    }
}
