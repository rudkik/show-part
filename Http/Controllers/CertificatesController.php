<?php

namespace App\Http\Controllers;

use App\Jobs\LeanerCertificateAdd;
use App\Jobs\LeanerScoreAdd;
use App\Models\Company;
use App\Models\Course;
use App\Models\GameBadge;
use App\Models\GameLeanerScore;
use App\Models\GameScore;
use App\Models\KnowledgeBaseMaterial;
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

class CertificatesController extends Controller
{
    public function index(){
        $user = \Auth::user();

        $project_certificates = ProjectLeanerCertificate::query()
            ->with(['projectCertificate', 'projectCertificate.project', 'projectCertificate.certificate'])
            ->where('leaner_id', $user->id)
            ->orderBy('project_leaner_certificates.created_at', 'asc')
            ->get();
        /*$certificates = [];
        foreach ($project_certificates as $project_certificate){
            if(empty($certificates[$project_certificate->projectCertificate->certificate_id])){
                $certificates[$project_certificate->projectCertificate->certificate_id] = [];
            }
            $certificates[$project_certificate->projectCertificate->certificate_id][] = $project_certificate;
        }*/

        return view('certificate_index', compact('user', 'project_certificates'));
    }

    public function download(ProjectLeanerCertificate $leanerCertificate){
        $template_file = '';
        foreach (json_decode($leanerCertificate->projectCertificate->certificate->template_file ?? '') as $file){
            $template_file = \Storage::disk(config('voyager.storage.disk'))->path($file->download_link) ?: '';
        }
        if($template_file){
            $course_name = ['ru' => '', 'kz' => ''];
            if(!empty($leanerCertificate->data['course_id'])){
                $course = Course::query()->where('id', $leanerCertificate->data['course_id'])->first();
                if(!empty($course)){
                    $course->load('translations');
                    $course_name['ru'] = $course->getTranslatedAttribute('name', 'ru');
                    $course_name['kz'] = $course->getTranslatedAttribute('name', 'kz');
                }
            }

            $test_name = ['ru' => '', 'kz' => ''];
            if(!empty($leanerCertificate->data['test_id'])){
                $test = Test::query()->where('id', $leanerCertificate->data['test_id'])->first();
                if(!empty($test)){
                    $test->load('translations');
                    $test_name['ru'] = $test->getTranslatedAttribute('name', 'ru');
                    $test_name['kz'] = $test->getTranslatedAttribute('name', 'kz');
                }
            }
            //$test_name = 'Тестовый тест';
            if(!empty($leanerCertificate) && !empty($leanerCertificate->projectCertificate) && !empty($leanerCertificate->projectCertificate->project)){
                $leanerCertificate->projectCertificate->project->load('translations');
            }
            $fields = [
                '${project_name}' => $leanerCertificate->projectCertificate->project->name ?? '',
                '${project_name_ru}' => $leanerCertificate->projectCertificate->project->getTranslatedAttribute('name', 'ru') ?? '',
                '${project_name_kz}' => $leanerCertificate->projectCertificate->project->getTranslatedAttribute('name', 'kz') ?? '',

                '${course_name}' => $course_name['ru'],
                '${course_name_ru}' => $course_name['ru'],
                '${course_name_kz}' => $course_name['kz'],

                '${test_name}' => $test_name['ru'],
                '${test_name_ru}' => $test_name['ru'],
                '${test_name_kz}' => $test_name['kz'],

                '${user_fio}' => $leanerCertificate->leaner->name ?? '',
                '${user_email}' => $leanerCertificate->leaner->email ?? '',
                '${cert_number}' => str_pad($leanerCertificate->id, 10, '0', STR_PAD_LEFT),
                '${cert_date}' => !empty($leanerCertificate->data['date']) ? date_create_from_format("Y-m-d", $leanerCertificate->data['date'])->format("d.m.Y") : $leanerCertificate->created_at->format('d.m.Y'),
                '${cert_datetime}' => $leanerCertificate->created_at->format('d.m.Y H:i'),

                '${company}' => $leanerCertificate->projectCertificate->project->company->name ?? '',
                '${company_ru}' => $leanerCertificate->projectCertificate->project->company->getTranslatedAttribute('name', 'ru') ?? '',
                '${company_kz}' => $leanerCertificate->projectCertificate->project->company->getTranslatedAttribute('name', 'kz') ?? '',
            ];

            /*$pdf = new \FPDM($template_file);
            //$pdf->support = "pdftk";
            $pdf->Load($fields, true); // second parameter: false if field values are in ISO-8859-1, true if UTF-8
            $pdf->Flatten();
            $pdf->Merge();
            $pdf->Output();*/

            /*header( "Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document" );
            header( 'Content-Disposition: attachment; filename=certificate_'.$leanerCertificate->id.'.pdf' );
            header('Content-Transfer-Encoding: binary');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Expires: 0');*/

            $tmpFile = '';
            $pdf = new Pdf($template_file);
            $pdf->fillForm($fields)
                ->needAppearances()
                ->flatten()
                ->replacementFont(public_path() . '/fonts/pdf/DejaVuSansCondensed.ttf')
                ->send('certificate_'.$leanerCertificate->id.'.pdf', true);
        }
        //exit();
    }
}
