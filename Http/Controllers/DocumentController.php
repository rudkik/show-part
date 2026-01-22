<?php

namespace App\Http\Controllers;

use App\Jobs\LeanerCertificateAdd;
use App\Jobs\LeanerScoreAdd;
use App\Models\Company;
use App\Models\Course;
use App\Models\Document;
use App\Models\DocumentAssignment;
use App\Models\DocumentObject;
use App\Models\DocumentObjectStateHistory;
use App\Models\DocumentObjectValue;
use App\Models\GameBadge;
use App\Models\GameLeanerScore;
use App\Models\GameScore;
use App\Models\Leaner;
use App\Models\Project;
use App\Models\ProjectCertificate;
use App\Models\ProjectLeaner;
use App\Models\ProjectLeanerCertificate;
use App\Models\ProjectLeanerCourseAnswer;
use App\Models\ProjectLeanerSheetStatus;
use App\Models\ProjectLeanerTestTimer;
use App\Models\ProjectRating;
use App\Models\ProjectSheet;
use App\Models\Test;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use mikehaertl\pdftk\Pdf;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Yajra\DataTables\DataTables;

class DocumentController extends Controller
{
    public function index(Request $request, $slug){
        $document = Document::query()
            ->where('slug', $slug)
            ->where('company_id', auth()->user()->latest_company_id)
            ->firstOrFail();

        $canAdd = in_array(0, $document->positions) || in_array(auth()->user()->position_id ?? 0, $document->positions);

        return view('document.index', compact('document', 'canAdd'));
    }

    public function list(Request $request, $slug){
        $user = auth()->user();

        $document = Document::query()
            ->where('slug', $slug)
            ->where('company_id', $user->latest_company_id)
            ->firstOrFail();

        $position = (int) (auth()->user()->position_id ?? 0);
        $docs = DocumentAssignment::query()
            ->join('document_object_state_histories', 'document_object_state_histories.assignment_stage', '=', 'document_assignments.id')
            ->whereRaw($position . ' MEMBER OF(`document_assignments`.`positions`)')
            ->where('document_object_state_histories.state', DocumentObjectStateHistory::STATE_SEND)
            ->groupBy('document_object_state_histories.object_id')
            ->pluck('document_object_state_histories.object_id')->toArray();

        $data  = DocumentObject::query()
            ->with(['objectValues'])
            ->where('owner_id', $user->id)
            ->whereIn('id', $docs, 'OR')
            ->get();

        $dt = Datatables::of($data)
            ->addColumn('created_at_formatted', function($data){
                return $data->created_at->format("d.m.Y H:i:s");
            }, 'created_at')
            ->addColumn('action', function($data) use($document){
                $res = '<div class="table-actions">
                            <a href="'.route('front.document.update', ['slug' => $document->slug, 'object' => $data->id]).'"><i class="ik ik-edit-2"></i></a>';
                if($data->state === DocumentObject::STATE_TEMPLATE){
                    $res .= '<a href="'.route('front.document.delete', ['slug' => $document->slug, 'object' => $data->id]).'"><i class="ik ik-trash-2 deleteObject"></i></a>';
                }

                return $res . '</div>';
            })->addColumn('object_state', function($data){
                return $data->getStateValue();
            });

        $rawColumns = ['action', 'object_state'];

        foreach ($document->fields as $field){
            if(!empty($field->settings['show_in_table']) && $field->settings['show_in_table']){
                $dt->addColumn($field->slug, function(DocumentObject $data) use($field){
                    return $data->getFieldStringValues($field) ?? '';
                });
                $rawColumns[] = $field->slug;
            }
        }

        return $dt->rawColumns($rawColumns)->make(true);
    }

    public function create(Request $request, $slug){
        $user = auth()->user();

        $document = Document::query()
            ->where('slug', $slug)
            ->where('company_id', $user->latest_company_id)
            ->firstOrFail();

        $canAdd = in_array(0, $document->positions) || in_array(auth()->user()->position_id ?? 0, $document->positions);
        if(!$canAdd){
            return redirect()->back()->with([
                'message'    => 'Вам не разрешено добавлять данный тип документа',
                'alert-type' => 'error'
            ]);
        }

        $object = new DocumentObject([
            'document_id' => $document->id,
        ]);
        $objectValues = $object->values();

        $canEdit = true;

        return view('document.edit', compact('document', 'object', 'objectValues', 'canEdit'));
    }

    public function store(Request $request, $slug){
        $user = auth()->user();

        $document = Document::query()
            ->where('slug', $slug)
            ->where('company_id', $user->latest_company_id)
            ->firstOrFail();

        $rules = [];
        $fieldNames = [];
        foreach ($document->fields as $field){
            if(!empty($field->settings['required']) && $field->settings['required']){
                $rules[$field->slug] = 'required';
                $fieldNames[$field->slug] = $field->title;
            }
        }

        $validator = Validator::make($request->all(), $rules, [], $fieldNames);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }
        try{
            $state = !empty($request->action) && $request->action == 'publish'
                ? DocumentObject::STATE_PUBLISH
                : DocumentObject::STATE_TEMPLATE;
            /**
             * @var DocumentObject $documentObject
             */
            $documentObject = DocumentObject::create([
                'document_id' => $document->id,
                'state' => $state
            ]);
            if($documentObject){
                $documentObject->refreshStates(DocumentObjectStateHistory::STATE_SEND);

                foreach ($document->fields as $field){
                    if(!empty($request->{$field->slug})){
                        $values = is_array($request->{$field->slug}) ? $request->{$field->slug} : [$request->{$field->slug}];
                        foreach ($values as $idx=>$value){
                            DocumentObjectValue::create([
                                'object_id' => $documentObject->id,
                                'field_id' => $field->id,
                                'idx' => $idx,
                                'value' => $value
                            ]);
                        }
                    }
                }
                return redirect()->route('front.document.update', ['slug' => $document->slug, 'object' => $documentObject->id])->with([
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

    public function update(Request $request, $slug, DocumentObject $object){
        $user = auth()->user();

        $document = Document::query()
            ->where('slug', $slug)
            ->where('company_id', $user->latest_company_id)
            ->firstOrFail();

        $position = (int) (auth()->user()->position_id ?? 0);
        $docs = DocumentAssignment::query()
            ->join('document_object_state_histories', 'document_object_state_histories.assignment_stage', '=', 'document_assignments.id')
            ->whereRaw($position . ' MEMBER OF(`document_assignments`.`positions`)')
            ->where('document_object_state_histories.state', DocumentObjectStateHistory::STATE_SEND)
            ->groupBy('document_object_state_histories.object_id')
            ->pluck('document_object_state_histories.object_id')->toArray();

        if($object->document_id !== $document->id || ($object->owner_id !== $user->id && !in_array($object->id, $docs))){
            return redirect()->route('front.document.index', $slug)->with([
                'message'    => 'Вы не можете открыть данный документ на редактирование',
                'alert-type' => 'error'
            ]);
        }
        $objectValues = $object->values();

        $canEdit = $object->state == DocumentObject::STATE_TEMPLATE;

        return view('document.edit', compact('document', 'object', 'objectValues', 'canEdit'));
    }

    public function edit(Request $request, $slug, DocumentObject $object){
        $user = auth()->user();

        $document = Document::query()
            ->where('slug', $slug)
            ->where('company_id', $user->latest_company_id)
            ->firstOrFail();

        if($object->document_id !== $document->id || $object->owner_id !== $user->id){
            return redirect()->route('front.document.index', $slug)->with([
                'message'    => 'Вы не можете редактировать данный документ',
                'alert-type' => 'error'
            ]);
        }

        $rules = [];
        $fieldNames = [];
        foreach ($document->fields as $field){
            if(!empty($field->settings['required']) && $field->settings['required']){
                $rules[$field->slug] = 'required';
                $fieldNames[$field->slug] = $field->title;
            }
        }

        $validator = Validator::make($request->all(), $rules, [], $fieldNames);

        if ($validator->fails()) {
            return redirect()->back()->withInput()->withErrors($validator);
        }

        $approvement_state = DocumentObjectStateHistory::STATE_SEND;
        if(!empty($request->action)){
            switch ($request->action){
                case 'publish':
                    $object->state = DocumentObject::STATE_PUBLISH;
                    break;
                case 'approve':
                    $approvement_state = DocumentObjectStateHistory::STATE_APPROVED;
                    break;
                case 'reject':
                    $approvement_state = DocumentObjectStateHistory::STATE_REJECTED;
                    break;
            }
        }

        try{
            if($object->save()){
                $object->refreshStates($approvement_state);

                $object->objectValues()->delete();

                foreach ($document->fields as $field){
                    if(!empty($request->{$field->slug})){
                        $values = is_array($request->{$field->slug}) ? $request->{$field->slug} : [$request->{$field->slug}];
                        foreach ($values as $idx=>$value){
                            DocumentObjectValue::create([
                                'object_id' => $object->id,
                                'field_id' => $field->id,
                                'idx' => $idx,
                                'value' => $value
                            ]);
                        }
                    }
                }

                return redirect()->route('front.document.index', ['slug' => $document->slug])->with([
                    'message'    => 'Документ был успешно сохранен!',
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

    public function delete(Request $request, $slug, DocumentObject $object){
        $user = auth()->user();

        $document = Document::query()
            ->where('slug', $slug)
            ->where('company_id', $user->latest_company_id)
            ->firstOrFail();

        if($object->document_id !== $document->id || $object->owner_id !== $user->id){
            return redirect()->route('front.document.index', $slug)->with([
                'message'    => 'Вы не можете редактировать данный документ',
                'alert-type' => 'error'
            ]);
        }

        $object->delete();

        return redirect()
            ->route('front.document.index', $slug)
            ->with([
                'message'    => __('voyager::generic.successfully_deleted'),
                'alert-type' => 'success',
            ]);
    }

}
