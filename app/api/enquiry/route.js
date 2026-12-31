import {mkdir,appendFile} from 'node:fs/promises'
export async function POST(request){
 const data=await request.json().catch(()=>null)
 if(data&&(data.website||!(data.elapsed>=3000))) return new Response(null,{status:201})
 if(!data || !['name','email','phone','message','project'].every(k=>typeof data[k]==='string'&&data[k].length<=1000)||!data.name.trim()||!/^[a-z0-9._%+-]+@[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/i.test(data.email)||!/^([+]91)?[6-9]\d{9}$/.test(data.phone)) return new Response(null,{status:400})
 const {name,email,phone,message,project}=data
 await mkdir('.private',{recursive:true})
 await appendFile('.private/enquiries.jsonl',JSON.stringify({date:new Date(),name,email,phone,message,project})+'\n',{mode:0o600})
 return new Response(null,{status:201})
}
