<?php

namespace App\Models;

use App\Jobs\LeanerCertificateAdd;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * @property integer $project_id
 * @property integer $leaner_id
 * @property integer $test_id
 * @property integer $iteration
 * @property string $started
 * @property string $finished
 * @property Leaner $leaner
 * @property Project $project
 * @property Test $test
 */
class ProjectLeanerTestTimer extends Model
{
    use \Awobaz\Compoships\Compoships;

    protected $primaryKey = ['project_id', 'leaner_id', 'test_id', 'iteration'];
    public $incrementing = false;
    public $timestamps = false;

    protected $dates = ['started', 'finished'];

    /**
     * @var array
     */
    protected $fillable = ['iteration', 'started', 'finished'];

    protected function setKeysForSaveQuery($query)
    {
        return $query->where('project_id', $this->getAttribute('project_id'))
            ->where('leaner_id', $this->getAttribute('leaner_id'))
            ->where('test_id', $this->getAttribute('test_id'))
            ->where('iteration', $this->getAttribute('iteration'));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function leaner()
    {
        return $this->belongsTo('App\Models\Leaner');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function project()
    {
        return $this->belongsTo('App\Models\Project');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function test()
    {
        return $this->belongsTo('App\Models\Test');
    }

    public function start(){
        $this->started = Carbon::now();
        return $this->save();
    }

    public function finish(){
        $this->finished = Carbon::now();
        $res = $this->save();

        LeanerCertificateAdd::dispatch($this->project, $this->leaner, ProjectCertificate::EVENT_PASS_TEST, ['test_id' => $this->test_id]);

        return $res;
    }

    public function checkPassed($quest_count, $pass_perc){
        $testTimer = $this;
        $rightAnswers = TestQuestion::query()
            ->select(['test_questions.id'])
            ->leftJoin('test_question_variants', 'test_questions.id', '=', 'test_question_variants.question_id')
            ->leftJoin('project_leaner_test_answers', function (JoinClause $leftJoin) use($testTimer) {
                //'test_question_variants.id', '=', 'project_leaner_test_answers.variant_id'
                $leftJoin->on('test_question_variants.id', '=', 'project_leaner_test_answers.variant_id')
                    ->on('project_leaner_test_answers.project_id', DB::raw($testTimer->project_id))
                    ->on('project_leaner_test_answers.leaner_id', DB::raw($testTimer->leaner_id))
                    ->on('project_leaner_test_answers.iteration', DB::raw($testTimer->iteration));
            })
            ->where('test_question_variants.right_answer', 1)
            ->where('test_questions.test_id', $testTimer->test_id)
            ->groupBy('test_question_variants.question_id')
            ->having(DB::raw('COUNT(DISTINCT test_question_variants.id)'), '=', DB::raw('COUNT(DISTINCT project_leaner_test_answers.variant_id)'))
            ->count();
        /*
        $rightAnswers = ProjectLeanerTestAnswer::query()
            ->where('project_id', $this->project_id)
            ->where('leaner_id', $this->leaner_id)
            ->where('test_id', $this->test_id)
            ->where('iteration', $this->iteration)
            ->leftJoin('test_question_variants', 'test_question_variants.id', '=', 'project_leaner_test_answers.variant_id')
            ->where('test_question_variants.right_answer', 1)
            ->count();*/

        $max_questions = $this->test->questions->count();
        if(!empty($quest_count)){ $max_questions = min($max_questions, $quest_count); }

        $passage_perc = $max_questions ? round($rightAnswers / $max_questions * 100) : 0;
        return empty($pass_perc) || $pass_perc <= $passage_perc;
    }
}
