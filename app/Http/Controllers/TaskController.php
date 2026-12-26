<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class TaskController {
    public function index(Request $request){
        $filters=$request->validate(['status'=>'sometimes|in:todo,doing,done','per_page'=>'sometimes|integer|min:1|max:100','page'=>'sometimes|integer|min:1']);
        $query=DB::table('tasks')->orderByDesc('id');
        if(isset($filters['status']))$query->where('status',$filters['status']);
        return response()->json($query->paginate($filters['per_page']??20)->withQueryString());
    }
    private function find(int $id){$task=DB::table('tasks')->where('id',$id)->first();abort_if(!$task,404);return $task;}
    public function show(int $id){return response()->json($this->find($id));}
    private function validate(Request $request,bool $partial=false):array{
        return $request->validate(['title'=>[$partial?'sometimes':'required','required','string','max:150'],'description'=>'sometimes|nullable|string|max:3000','status'=>'sometimes|in:todo,doing,done','due_on'=>'sometimes|nullable|date_format:Y-m-d']);
    }
    public function store(Request $request){
        $data=$this->validate($request);
        $id=DB::table('tasks')->insertGetId($data+['status'=>'todo','created_at'=>now(),'updated_at'=>now()]);
        return response()->json($this->find($id),201)->header('Location',url('/api/tasks/'.$id));
    }
    public function update(Request $request,int $id){
        $this->find($id); $data=$this->validate($request,true);
        DB::table('tasks')->where('id',$id)->update($data+['updated_at'=>now()]);
        return $this->show($id);
    }
    public function destroy(int $id){
        abort_if(DB::table('tasks')->where('id',$id)->delete()!==1,404);
        return response()->noContent();
    }
}
