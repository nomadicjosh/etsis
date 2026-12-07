/* Fictional current responses use the single prerequisite draft contract. */
function prerequisiteCurrent(path,data){
    if(path==='/sis/ui/data/courses/'&&Array.isArray(data?.items))return{...data,items:[...data.items].sort((a,b)=>b.id.localeCompare(a.id))};
    if(!path.endsWith('/prerequisite-groups/')||!data?.course)return data;
    const value={rule:null,minimum_requirements:null,credit_origin:null,requirement_credit_origins:null,completion_windows:null,equivalents:null,corequisites:[],...data};
    const ids=new Set([...value.groups.flat(),...value.corequisites,...Object.values(value.equivalents||{}).flat()]);
    value.courses=value.courses.filter(row=>ids.has(row.id));
    return value;
}
module.exports={prerequisiteCurrent};
